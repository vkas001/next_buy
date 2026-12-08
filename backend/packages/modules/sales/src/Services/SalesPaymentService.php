<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Services;

use App\Services\Accounting\VoucherPostingService;
use Ibiz\Modules\Accounting\Models\Voucher\VoucherType;
use Ibiz\Modules\Masters\Models\PaymentMethod;
use Ibiz\Modules\Sales\Models\SalesDocument;
use Ibiz\Modules\Sales\Models\SalesPayment;
use Ibiz\Modules\Sales\Support\SalesAccountResolver;
use Ibiz\Modules\Sales\Support\SalesNumberAllocator;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/**
 * Owns the sales payment (receipt / collection) lifecycle: pending → completed
 * (or settled) | cancelled (skill R3/R4).
 *
 * A payment is created pending and is only editable while pending. Posting
 * row-locks the payment and its linked document, rejects an over-payment against
 * the document's outstanding balance, posts one balanced receipt voucher
 * (DR cash/bank, CR customer receivable) through the shared posting kernel and
 * recomputes the document's paid/balance from every successful payment.
 *
 * Money is integer minor units (paisa). `payment_number`, `change_due`,
 * `payment_status`, the creator and every total are server-owned (skill D6).
 */
final class SalesPaymentService
{
    public const SOURCE_TYPE = 'sales_payment';

    public const CANCELLATION_SOURCE_TYPE = 'sales_payment_cancellation';

    private const NUMBERING_TYPE_KEY = 'sales.payment';

    private const NUMBER_PREFIX = 'RCPT';

    private const DEFAULT_SERIES = 'receipt';

    public function __construct(
        protected VoucherPostingService $voucherPosting,
        protected SalesAccountResolver $accountResolver,
        protected SalesNumberAllocator $numberAllocator,
    ) {}

    /**
     * Create a pending payment against a posted sales document.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, int $userId): SalesPayment
    {
        return $this->transaction(function () use ($data, $userId): SalesPayment {
            $document = $this->resolveDocument((int) $data['sales_document_id']);
            $this->assertDocumentAcceptsPayment($document);

            $amount = (int) $data['amount'];

            if ($amount <= 0) {
                abort(422, 'A sales payment must have a positive amount.');
            }

            if ($amount > $this->outstandingFor($document)) {
                abort(422, 'The payment amount exceeds the outstanding balance of the sales document.');
            }

            $tender = array_key_exists('tender_amount', $data) && $data['tender_amount'] !== null
                ? (int) $data['tender_amount']
                : null;

            $payment = new SalesPayment;
            $payment->fill([
                'sales_document_id' => (int) $document->id,
                'fiscal_year_id' => $data['fiscal_year_id'] ?? $document->fiscal_year_id ?? config('tenant.fiscal_year_id'),
                'payment_method_id' => $data['payment_method_id'] ?? null,
                'payment_date' => $data['payment_date'] ?? now()->toDateString(),
                'payment_type' => $data['payment_type'] ?? 'cash',
                'amount' => $amount,
                'tender_amount' => $tender,
                'change_due' => $this->changeDue($amount, $tender),
                'payment_status' => SalesPayment::STATUS_PENDING,
                'reference_number' => $data['reference_number'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by_user_id' => $userId,
                'currency_id' => $document->currency_id,
                'currency_code' => $document->currency_code,
                'amount_factor' => $document->amount_factor,
                'calculation_scale' => $document->calculation_scale,
                'posting_scale' => $document->posting_scale,
                'rounding_method' => $document->rounding_method,
            ]);

            $payment->payment_number = $this->numberAllocator->allocate(
                self::NUMBERING_TYPE_KEY,
                self::NUMBER_PREFIX,
                self::DEFAULT_SERIES,
                SalesPayment::class,
                $payment->fiscal_year_id === null ? null : (int) $payment->fiscal_year_id,
                'payment_number',
            );

            $payment->save();

            return $this->load($payment);
        });
    }

    /**
     * Replace a pending payment's editable content (pending-only).
     *
     * @param  array<string, mixed>  $data
     */
    public function update(SalesPayment $payment, array $data): SalesPayment
    {
        return $this->transaction(function () use ($payment, $data): SalesPayment {
            $locked = $this->lockPayment($payment);
            $this->assertPending($locked, 'edited');

            $document = $this->resolveDocument(
                (int) ($data['sales_document_id'] ?? $locked->sales_document_id)
            );
            $this->assertDocumentAcceptsPayment($document);

            foreach ([
                'fiscal_year_id',
                'payment_method_id',
                'payment_date',
                'payment_type',
                'payment_status',
                'reference_number',
                'notes',
                'created_by_user_id',
            ] as $serverOwned) {
                unset($data[$serverOwned]);
            }

            $locked->sales_document_id = (int) $document->id;

            foreach (['payment_method_id', 'payment_date', 'payment_type', 'reference_number', 'notes'] as $field) {
                if (array_key_exists($field, $data)) {
                    $locked->{$field} = $data[$field];
                }
            }

            $amount = array_key_exists('amount', $data) ? (int) $data['amount'] : (int) $locked->amount;

            if ($amount <= 0) {
                abort(422, 'A sales payment must have a positive amount.');
            }

            $tender = array_key_exists('tender_amount', $data)
                ? ($data['tender_amount'] === null ? null : (int) $data['tender_amount'])
                : ($locked->tender_amount === null ? null : (int) $locked->tender_amount);

            if ($amount > $this->outstandingFor($document, (int) $locked->id)) {
                abort(422, 'The payment amount exceeds the outstanding balance of the sales document.');
            }

            $locked->amount = $amount;
            $locked->tender_amount = $tender;
            $locked->change_due = $this->changeDue($amount, $tender);
            $locked->save();

            return $this->load($locked);
        });
    }

    /**
     * Discard a pending payment (pending-only; posted payments are immutable).
     */
    public function destroy(SalesPayment $payment): void
    {
        $this->transaction(function () use ($payment): void {
            $locked = $this->lockPayment($payment);
            $this->assertPending($locked, 'deleted');

            $locked->delete();
        });
    }

    /**
     * Row-locked, idempotent post: pending → completed|settled in one transaction.
     *
     * Posts the balanced receipt voucher (DR cash/bank, CR customer receivable)
     * and recomputes the document's paid/balance from every successful payment.
     */
    public function post(SalesPayment $payment): SalesPayment
    {
        return $this->transaction(function () use ($payment): SalesPayment {
            $locked = $this->lockPayment($payment);

            if ($locked->payment_status === SalesPayment::STATUS_CANCELLED) {
                abort(409, 'A cancelled sales payment cannot be posted.');
            }

            $existing = $this->voucherPosting->existingFor(self::SOURCE_TYPE, (int) $locked->id);

            if ($locked->isSuccessful() || $existing !== null) {
                return $this->load($locked);
            }

            $document = $this->resolveDocument((int) $locked->sales_document_id);
            $this->assertDocumentAcceptsPayment($document);

            $locked->payment_status = $locked->payment_type === 'cash'
                ? SalesPayment::STATUS_COMPLETED
                : SalesPayment::STATUS_SETTLED;
            // Net of change: captured tendered cash less the change returned, so
            // netPaidAmount() equals the applied payment amount exactly.
            $locked->captured_amount = (int) $locked->amount + (int) ($locked->change_due ?? 0);
            $locked->processed_at = now();

            $net = $locked->netPaidAmount();

            if ($net <= 0) {
                abort(422, 'A sales payment must have a positive net amount to post.');
            }

            if ($this->paidTotalFor((int) $document->id, (int) $locked->id) + $net > (int) $document->total_amount) {
                abort(422, 'The payment would exceed the total amount of the sales document.');
            }

            $this->voucherPosting->post([
                'number' => 'RCPT-'.str_pad((string) $locked->id, 8, '0', STR_PAD_LEFT),
                'date' => $locked->payment_date?->format('Y-m-d') ?? now()->format('Y-m-d'),
                'voucher_type_id' => (int) $this->resolveVoucherType()->id,
                'narration' => 'Sales receipt '.$locked->payment_number,
                'reference' => $locked->payment_number,
                'source_type' => self::SOURCE_TYPE,
                'source_id' => (int) $locked->id,
                'entries' => $this->buildEntries($locked, $document, $net, reverse: false),
            ]);

            $locked->save();

            $this->recomputeDocument($document);

            return $this->load($locked);
        });
    }

    /**
     * Cancel a payment. A successful payment posts a reversing voucher and its
     * amount is removed from the document; a pending payment is simply voided.
     */
    public function cancel(SalesPayment $payment, ?string $reason = null): SalesPayment
    {
        return $this->transaction(function () use ($payment, $reason): SalesPayment {
            $locked = $this->lockPayment($payment);

            if ($locked->payment_status === SalesPayment::STATUS_CANCELLED) {
                return $this->load($locked);
            }

            if ($locked->isSuccessful()) {
                $this->postReversalVoucher($locked);
            }

            $locked->payment_status = SalesPayment::STATUS_CANCELLED;

            if ($reason !== null && trim($reason) !== '') {
                $locked->notes = trim(($locked->notes !== null ? $locked->notes."\n" : '').$reason);
            }

            $locked->save();

            $this->recomputeDocument($this->resolveDocument((int) $locked->sales_document_id));

            return $this->load($locked);
        });
    }

    /**
     * Post the reversal of a successful receipt (DR customer receivable,
     * CR cash/bank). Idempotent through the shared posting kernel.
     */
    private function postReversalVoucher(SalesPayment $payment): void
    {
        if ($this->voucherPosting->existingFor(self::CANCELLATION_SOURCE_TYPE, (int) $payment->id) !== null) {
            return;
        }

        $amount = $payment->netPaidAmount();

        if ($amount <= 0) {
            return;
        }

        $document = $this->resolveDocument((int) $payment->sales_document_id);

        $this->voucherPosting->post([
            'number' => 'RVX-'.str_pad((string) $payment->id, 8, '0', STR_PAD_LEFT),
            'date' => now()->format('Y-m-d'),
            'voucher_type_id' => (int) $this->resolveVoucherType()->id,
            'narration' => 'Cancellation of sales receipt '.$payment->payment_number,
            'reference' => $payment->payment_number,
            'source_type' => self::CANCELLATION_SOURCE_TYPE,
            'source_id' => (int) $payment->id,
            'entries' => $this->buildEntries($payment, $document, $amount, reverse: true),
        ]);
    }

    /**
     * Build the balanced receipt voucher: DR cash/bank, CR customer receivable.
     *
     * @return array<int, array{account_id: int, type: 'D'|'C', amount: int, narration: string}>
     */
    private function buildEntries(
        SalesPayment $payment,
        SalesDocument $document,
        int $amount,
        bool $reverse,
    ): array {
        $customerAccount = $this->resolveCustomerAccount($document);

        if ($customerAccount === null) {
            abort(422, 'No customer receivable account could be resolved for this sales payment.');
        }

        $receiptAccount = $this->resolveReceiptAccount($payment);

        if ($receiptAccount === null) {
            abort(422, 'No cash/bank account could be resolved for this sales payment.');
        }

        if ($reverse) {
            return [
                [
                    'account_id' => $customerAccount,
                    'type' => 'D',
                    'amount' => $amount,
                    'narration' => 'Customer receivable reversal',
                ],
                [
                    'account_id' => $receiptAccount,
                    'type' => 'C',
                    'amount' => $amount,
                    'narration' => 'Cash/Bank reversal',
                ],
            ];
        }

        return [
            [
                'account_id' => $receiptAccount,
                'type' => 'D',
                'amount' => $amount,
                'narration' => 'Cash/Bank',
            ],
            [
                'account_id' => $customerAccount,
                'type' => 'C',
                'amount' => $amount,
                'narration' => 'Customer receivable',
            ],
        ];
    }

    /**
     * Resolve the cash/bank account from the payment method's mapped account,
     * falling back to the company's cash/bank account.
     */
    private function resolveReceiptAccount(SalesPayment $payment): ?int
    {
        if ($payment->payment_method_id !== null) {
            $method = PaymentMethod::query()->find($payment->payment_method_id);
            $resolved = $this->accountResolver->resolve($method?->company_account_id, [], null);

            if ($resolved !== null) {
                return $resolved;
            }
        }

        return $this->accountResolver->resolve(
            null,
            ['CASH', 'Cash Account', 'BANK', 'Bank Account'],
            null,
        );
    }

    private function resolveCustomerAccount(SalesDocument $document): ?int
    {
        return $this->accountResolver->resolve(
            $document->customer_id,
            ['SUNDRY_DEBTORS', 'Sundry Debtors', 'CUSTOMER_LEDGER', 'Customer Ledger', 'Trade Receivables'],
            null,
        );
    }

    /**
     * Recompute the linked document's paid totals from every successful
     * payment. `balance_due` is a generated column, so it derives automatically.
     */
    private function recomputeDocument(SalesDocument $document): void
    {
        $locked = SalesDocument::query()
            ->whereKey($document->getKey())
            ->lockForUpdate()
            ->first();

        if ($locked === null) {
            return;
        }

        $paid = $this->paidTotalFor((int) $locked->id);

        $locked->forceFill([
            'amount_paid' => $paid,
            'paid_amount' => $paid,
        ])->save();
    }

    /**
     * Total successfully collected (net of change/refunds) for a document.
     */
    private function paidTotalFor(int $documentId, ?int $excludePaymentId = null): int
    {
        $query = SalesPayment::query()
            ->where('sales_document_id', $documentId)
            ->whereIn('payment_status', SalesPayment::successfulStatuses());

        if ($excludePaymentId !== null) {
            $query->whereKeyNot($excludePaymentId);
        }

        $total = 0;

        foreach ($query->get() as $payment) {
            $total += $payment->netPaidAmount();
        }

        return $total;
    }

    private function outstandingFor(SalesDocument $document, ?int $excludePaymentId = null): int
    {
        return max(
            (int) $document->total_amount - $this->paidTotalFor((int) $document->id, $excludePaymentId),
            0,
        );
    }

    private function changeDue(int $amount, ?int $tender): ?int
    {
        if ($tender === null) {
            return null;
        }

        return max($tender - $amount, 0);
    }

    private function assertDocumentAcceptsPayment(SalesDocument $document): void
    {
        if ($document->document_status !== 'posted' || $document->cancelled_at !== null) {
            abort(422, 'Payments can only be recorded against a posted sales document.');
        }
    }

    private function assertPending(SalesPayment $payment, string $verb): void
    {
        if ($payment->payment_status !== SalesPayment::STATUS_PENDING) {
            abort(422, "Only pending sales payments can be {$verb}.");
        }
    }

    private function resolveDocument(int $id): SalesDocument
    {
        return SalesDocument::query()
            ->whereKey($id)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function lockPayment(SalesPayment $payment): SalesPayment
    {
        return SalesPayment::query()
            ->whereKey($payment->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function load(SalesPayment $payment): SalesPayment
    {
        return $payment->fresh(['paymentMethod', 'document']);
    }

    private function resolveVoucherType(): VoucherType
    {
        $type = VoucherType::query()
            ->where(function ($query): void {
                $query->where('code', 'RV')->orWhere('name', 'Receipt Voucher');
            })
            ->first();

        return $type ?? VoucherType::query()->firstOrCreate(
            ['code' => 'RV'],
            [
                'name' => 'Receipt Voucher',
                'affects_inventory' => 'no',
                'affects_accounting' => 'yes',
                'is_active' => true,
            ],
        );
    }

    private function transaction(callable $callback): mixed
    {
        return $this->connection()->transaction($callback);
    }

    private function connection(): Connection
    {
        return DB::connection('company');
    }
}
