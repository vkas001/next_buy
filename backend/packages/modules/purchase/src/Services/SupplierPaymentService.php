<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Services;

use App\Services\Accounting\VoucherPostingService;
use Ibiz\Modules\Accounting\Models\Voucher\VoucherType;
use Ibiz\Modules\Masters\Models\PaymentMethod;
use Ibiz\Modules\Purchase\Exceptions\PurchaseBlockerException;
use Ibiz\Modules\Purchase\Models\PurchaseBill;
use Ibiz\Modules\Purchase\Models\SupplierPayment;
use Ibiz\Modules\Purchase\Support\CompanyAccountResolver;
use Ibiz\Modules\Purchase\Support\PurchaseNumberAllocator;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Owns the Supplier Payment lifecycle (draft → posted | cancelled).
 *
 * Design §3.4 (v2-purchase-design.md): a payment locks the payment row and
 * every allocated bill, blocks over-allocation, and posts one balanced
 * liability voucher (DR supplier payable, CR cash/bank) inside a single
 * transaction. Each allocation is capped at the bill's outstanding balance
 * (`min(requested, bill.balance_amount)`) and the allocations in total may
 * never exceed the payment amount. Posting is row-locked and idempotent —
 * a document must never post its ledger effect twice (skill R4). Money is
 * integer minor units (skill R58).
 */
final class SupplierPaymentService
{
    public const SOURCE_TYPE = 'supplier_payment';

    public function __construct(
        protected VoucherPostingService $voucherPosting,
        protected CompanyAccountResolver $companyAccountResolver,
        protected PurchaseNumberAllocator $numberAllocator,
    ) {}

    /**
     * Create a draft payment with its bill allocations.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, int $userId): SupplierPayment
    {
        return $this->connection()->transaction(function () use ($data, $userId): SupplierPayment {
            $payment = new SupplierPayment;
            $payment->fill([
                'fiscal_year_id' => $this->resolveFiscalYearId($data),
                'supplier_account_id' => $data['supplier_account_id'],
                'payment_date' => $data['payment_date'],
                'payment_method_id' => $data['payment_method_id'] ?? null,
                'cash_bank_account_id' => $data['cash_bank_account_id'] ?? null,
                'amount' => (int) $data['amount'],
                'reference_no' => $data['reference_no'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => 'draft',
            ]);
            $payment->created_by = $userId;
            $payment->payment_no = $this->numberAllocator->allocate(
                'purchase.payment',
                'SP',
                'supplier_payment',
                SupplierPayment::class,
                $payment->fiscal_year_id,
                'payment_no'
            );
            $payment->save();

            $this->syncAllocations($payment, array_values((array) ($data['allocations'] ?? [])));

            return $this->loadPayment($payment);
        });
    }

    /**
     * Replace a draft payment's editable content and allocations.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(SupplierPayment $payment, array $data): SupplierPayment
    {
        return $this->connection()->transaction(function () use ($payment, $data): SupplierPayment {
            $locked = $this->lockPayment($payment);
            $this->assertDraft($locked);

            $header = [
                'fiscal_year_id',
                'supplier_account_id',
                'payment_date',
                'payment_method_id',
                'cash_bank_account_id',
                'reference_no',
                'notes',
            ];

            foreach ($header as $field) {
                if (array_key_exists($field, $data)) {
                    $locked->{$field} = $data[$field];
                }
            }

            if (array_key_exists('amount', $data)) {
                $locked->amount = (int) $data['amount'];
            }

            $locked->save();

            if (array_key_exists('allocations', $data)) {
                $this->syncAllocations($locked, array_values((array) $data['allocations']));
            }

            return $this->loadPayment($locked);
        });
    }

    /**
     * Discard a draft payment (draft-only; posted payments are immutable).
     */
    public function destroy(SupplierPayment $payment): void
    {
        $this->connection()->transaction(function () use ($payment): void {
            $locked = $this->lockPayment($payment);

            if ($locked->status !== 'draft') {
                throw new PurchaseBlockerException(
                    'supplier_payment_not_deletable',
                    'Only draft supplier payments can be deleted.'
                );
            }

            $locked->allocations()->delete();
            $locked->delete();
        });
    }

    /**
     * Cancel a draft payment. A posted payment cannot be cancelled.
     */
    public function cancel(SupplierPayment $payment): SupplierPayment
    {
        return $this->connection()->transaction(function () use ($payment): SupplierPayment {
            $locked = $this->lockPayment($payment);

            if ($locked->status === 'posted') {
                throw new PurchaseBlockerException(
                    'supplier_payment_posted',
                    'A posted supplier payment cannot be cancelled.'
                );
            }

            if ($locked->status === 'cancelled') {
                return $this->loadPayment($locked);
            }

            $locked->status = 'cancelled';
            $locked->cancelled_by = $this->actorId();
            $locked->cancelled_at = now();
            $locked->save();

            return $this->loadPayment($locked);
        });
    }

    /**
     * Row-locked, idempotent post: draft → posted in one transaction.
     *
     * Re-locks every allocated bill, caps each allocation at the bill's
     * current balance, updates `paid_amount` / `balance_amount`, and posts the
     * balanced liability voucher (DR supplier payable, CR cash/bank).
     */
    public function post(SupplierPayment $payment): SupplierPayment
    {
        return $this->connection()->transaction(function () use ($payment): SupplierPayment {
            $locked = $this->lockPayment($payment);

            if ($locked->status === 'cancelled') {
                throw new PurchaseBlockerException(
                    'supplier_payment_cancelled',
                    'A cancelled supplier payment cannot be posted.'
                );
            }

            $existing = $this->voucherPosting->existingFor(self::SOURCE_TYPE, (int) $locked->id);

            if ($locked->status === 'posted' || $existing !== null) {
                return $this->loadPayment($locked);
            }

            $this->applyAllocationsToBills($locked);

            $entries = $this->buildVoucherEntries($locked);

            $this->voucherPosting->post([
                'number' => 'SPV-'.str_pad((string) $locked->id, 8, '0', STR_PAD_LEFT),
                'date' => $locked->payment_date?->format('Y-m-d') ?? now()->format('Y-m-d'),
                'voucher_type_id' => (int) $this->resolveVoucherType()->id,
                'narration' => 'Supplier payment '.$locked->payment_no,
                'reference' => $locked->payment_no,
                'source_type' => self::SOURCE_TYPE,
                'source_id' => (int) $locked->id,
                'entries' => $entries,
            ]);

            $locked->status = 'posted';
            $locked->posted_by = $this->actorId();
            $locked->posted_at = now();
            $locked->save();

            return $this->loadPayment($locked);
        });
    }

    /**
     * Cap every stored allocation at the bill's outstanding balance, reject an
     * over-allocation against the payment amount, then advance each bill.
     */
    private function applyAllocationsToBills(SupplierPayment $payment): void
    {
        $amount = (int) $payment->amount;
        $total = 0;

        foreach ($payment->allocations()->get() as $allocation) {
            $bill = PurchaseBill::query()
                ->whereKey($allocation->purchase_bill_id)
                ->lockForUpdate()
                ->first();

            if ($bill === null) {
                throw new PurchaseBlockerException(
                    'supplier_payment_bill_missing',
                    "Allocated purchase bill #{$allocation->purchase_bill_id} could not be found."
                );
            }

            if ((int) $bill->supplier_account_id !== (int) $payment->supplier_account_id) {
                throw new PurchaseBlockerException(
                    'supplier_payment_supplier_mismatch',
                    "Purchase bill {$bill->bill_no} belongs to a different supplier than this payment."
                );
            }

            $balance = max((int) $bill->balance_amount, 0);
            $capped = min((int) $allocation->amount, $balance);

            if ($capped <= 0) {
                throw new PurchaseBlockerException(
                    'purchase_bill_already_settled',
                    "Purchase bill {$bill->bill_no} has no outstanding balance to allocate."
                );
            }

            if ($capped !== (int) $allocation->amount) {
                $allocation->amount = $capped;
                $allocation->save();
            }

            $total += $capped;

            $paid = (int) $bill->paid_amount + $capped;
            $bill->paid_amount = $paid;
            $bill->balance_amount = max((int) $bill->grand_total - $paid, 0);
            $bill->save();
        }

        if ($total > $amount) {
            throw new PurchaseBlockerException(
                'supplier_payment_over_allocation',
                'The sum of bill allocations may not exceed the payment amount.'
            );
        }
    }

    /**
     * Build the balanced payment voucher (DR supplier payable, CR cash/bank).
     *
     * @return array<int, array{account_id: int, type: 'D'|'C', amount: int, narration: string}>
     */
    private function buildVoucherEntries(SupplierPayment $payment): array
    {
        $amount = (int) $payment->amount;

        if ($amount <= 0) {
            throw new PurchaseBlockerException(
                'supplier_payment_amount_invalid',
                'A supplier payment must have a positive amount to post.'
            );
        }

        $supplierAccount = $this->companyAccountResolver->resolve(
            $payment->supplier_account_id,
            ['SUNDRY_CREDITORS', 'Sundry Creditors', 'SUPPLIER_LEDGER', 'Supplier Ledger'],
            'supplier%'
        );

        if ($supplierAccount === null) {
            throw new PurchaseBlockerException(
                'supplier_account_missing',
                'No supplier payable account could be resolved for this payment.'
            );
        }

        $cashAccount = $this->resolveCashAccount($payment);

        if ($cashAccount === null) {
            throw new PurchaseBlockerException(
                'cash_bank_account_missing',
                'No cash/bank account could be resolved for this payment.'
            );
        }

        return [
            [
                'account_id' => $supplierAccount,
                'type' => 'D',
                'amount' => $amount,
                'narration' => 'Supplier payable',
            ],
            [
                'account_id' => $cashAccount,
                'type' => 'C',
                'amount' => $amount,
                'narration' => 'Cash/Bank',
            ],
        ];
    }

    /**
     * Resolve the cash/bank account from the payment, falling back to the
     * mapped account of the selected payment method.
     */
    private function resolveCashAccount(SupplierPayment $payment): ?int
    {
        $account = $this->companyAccountResolver->resolve(
            $payment->cash_bank_account_id,
            ['CASH', 'Cash Account', 'BANK', 'Bank Account'],
            null
        );

        if ($account !== null) {
            return $account;
        }

        if ($payment->payment_method_id === null) {
            return null;
        }

        $method = PaymentMethod::query()->find($payment->payment_method_id);

        return $this->companyAccountResolver->resolve($method?->account_id, [], null);
    }

    /**
     * Persist allocations, capping each against the bill balance and blocking
     * a total that exceeds the payment amount.
     *
     * @param  array<int, array<string, mixed>>  $allocations
     */
    private function syncAllocations(SupplierPayment $payment, array $allocations): void
    {
        $payment->allocations()->delete();

        $amount = (int) $payment->amount;
        $total = 0;
        $seen = [];

        foreach ($allocations as $allocation) {
            $billId = (int) ($allocation['purchase_bill_id'] ?? 0);
            $requested = (int) ($allocation['amount'] ?? 0);

            if ($billId <= 0 || $requested <= 0) {
                continue;
            }

            if (isset($seen[$billId])) {
                throw new PurchaseBlockerException(
                    'supplier_payment_duplicate_allocation',
                    'A purchase bill may only be allocated once per payment.'
                );
            }

            $seen[$billId] = true;

            $bill = PurchaseBill::query()->whereKey($billId)->lockForUpdate()->first();

            if ($bill === null) {
                throw new PurchaseBlockerException(
                    'supplier_payment_bill_missing',
                    "Allocated purchase bill #{$billId} could not be found."
                );
            }

            if ($bill->status !== 'posted') {
                throw new PurchaseBlockerException(
                    'supplier_payment_bill_not_posted',
                    "Purchase bill {$bill->bill_no} must be posted before it can receive a payment."
                );
            }

            if ((int) $bill->supplier_account_id !== (int) $payment->supplier_account_id) {
                throw new PurchaseBlockerException(
                    'supplier_payment_supplier_mismatch',
                    "Purchase bill {$bill->bill_no} belongs to a different supplier than this payment."
                );
            }

            $balance = max((int) $bill->balance_amount, 0);
            $capped = min($requested, $balance);

            if ($capped <= 0) {
                throw new PurchaseBlockerException(
                    'purchase_bill_already_settled',
                    "Purchase bill {$bill->bill_no} has no outstanding balance to allocate."
                );
            }

            $payment->allocations()->create([
                'purchase_bill_id' => $billId,
                'amount' => $capped,
            ]);

            $total += $capped;
        }

        if ($total > $amount) {
            throw new PurchaseBlockerException(
                'supplier_payment_over_allocation',
                'The sum of bill allocations may not exceed the payment amount.'
            );
        }
    }

    private function assertDraft(SupplierPayment $payment): void
    {
        if ($payment->status !== 'draft') {
            throw new PurchaseBlockerException(
                'supplier_payment_not_editable',
                "A {$payment->status} supplier payment cannot be edited."
            );
        }
    }

    private function lockPayment(SupplierPayment $payment): SupplierPayment
    {
        return SupplierPayment::query()
            ->whereKey($payment->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function loadPayment(SupplierPayment $payment): SupplierPayment
    {
        return $payment->fresh(['allocations.purchaseBill', 'supplier', 'cashBankAccount']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveFiscalYearId(array $data): int
    {
        $fiscalYearId = $data['fiscal_year_id'] ?? config('tenant.fiscal_year_id');

        if ($fiscalYearId === null) {
            throw new PurchaseBlockerException(
                'fiscal_year_missing',
                'A fiscal year is required to create a supplier payment.'
            );
        }

        return (int) $fiscalYearId;
    }

    private function resolveVoucherType(): VoucherType
    {
        $type = VoucherType::query()
            ->where(function ($query): void {
                $query->where('code', 'PV')->orWhere('name', 'Payment Voucher');
            })
            ->first();

        return $type ?? VoucherType::query()->firstOrCreate(
            ['code' => 'PV'],
            [
                'name' => 'Payment Voucher',
                'affects_inventory' => 'no',
                'affects_accounting' => 'yes',
                'is_active' => true,
            ]
        );
    }

    private function actorId(): ?int
    {
        $id = Auth::guard('api')->id() ?? Auth::id();

        return $id !== null ? (int) $id : null;
    }

    private function connection(): Connection
    {
        return DB::connection('company');
    }
}
