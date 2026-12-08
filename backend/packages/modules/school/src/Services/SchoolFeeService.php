<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Services;

use Ibiz\Contracts\Interfaces\PostTransaction;
use Ibiz\Modules\Masters\Services\DocumentNumberService;
use Ibiz\Modules\School\Models\SchoolFeeInvoice;
use Ibiz\Modules\School\Models\SchoolFeeStructure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * School fee billing: generate an invoice from a fee structure (totals
 * snapshotted server-side), record receipts, and keep the invoice's paid amount
 * and status in sync. Money is integer minor units.
 *
 * Fee money reaches the shared ledger through the composition seam
 * ({@see PostTransaction}): an invoice posts Dr fee-receivable / Cr fee-income,
 * a receipt posts Dr cash|bank / Cr fee-receivable, and cancelling an unpaid
 * invoice reverses the original posting. The invoice/receipt tables remain the
 * domain record (a projection of the ledger effect). Fees are treated as
 * non-VAT here; per-fee-head tax is a follow-up.
 */
class SchoolFeeService
{
    /**
     * Ledger account references resolved by the poster against
     * `company_accounts` (code or alias) — the universal chart codes seeded by
     * CompanyAccountingBootstrapService.
     */
    private const RECEIVABLE_ACCOUNT = 'SUNDRY_DEBTORS';

    private const INCOME_ACCOUNT = 'SERVICE_SALES';

    private const CASH_ACCOUNT = 'CASH';

    private const BANK_ACCOUNT = 'BANK';

    private const SOURCE_INVOICE = 'school_fee_invoice';

    private const SOURCE_RECEIPT = 'school_fee_receipt';

    private const SOURCE_INVOICE_CANCELLED = 'school_fee_invoice_cancelled';

    public function __construct(
        private readonly DocumentNumberService $numbering,
        private readonly PostTransaction $ledger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function generateInvoice(array $data): SchoolFeeInvoice
    {
        return DB::connection('company')->transaction(function () use ($data): SchoolFeeInvoice {
            $structureId = $data['structure_id'] ?? null;
            $total = 0;

            if ($structureId) {
                $structure = SchoolFeeStructure::query()->with('lines')->find($structureId);
                $total = $structure ? (int) $structure->lines->sum('amount_minor') : 0;
            }

            $invoice = SchoolFeeInvoice::query()->create([
                'student_id' => (int) $data['student_id'],
                'structure_id' => $structureId,
                'invoice_no' => $this->numbering->allocate([
                    'numbering_type_key' => 'school.fee_invoice',
                    'document_type' => 'fee_invoice',
                ]),
                'period' => (string) $data['period'],
                'issued_on' => $data['issued_on'] ?? now()->toDateString(),
                'due_on' => $data['due_on'] ?? null,
                'total_minor' => $total,
                'paid_minor' => 0,
                'status' => $total === 0 ? SchoolFeeInvoice::STATUS_PAID : SchoolFeeInvoice::STATUS_UNPAID,
            ]);

            if ($total > 0) {
                $this->ledger->post(self::SOURCE_INVOICE, (int) $invoice->id, $this->companyId(), [
                    ['account' => self::RECEIVABLE_ACCOUNT, 'type' => 'D', 'amount' => $total, 'narration' => 'Fee invoice '.$invoice->invoice_no],
                    ['account' => self::INCOME_ACCOUNT, 'type' => 'C', 'amount' => $total, 'narration' => 'Fee income'],
                ]);
            }

            return $invoice->load(['student', 'structure.lines.feeHead', 'receipts']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function recordReceipt(SchoolFeeInvoice $invoice, array $data): SchoolFeeInvoice
    {
        if ($invoice->status === SchoolFeeInvoice::STATUS_CANCELLED) {
            throw ValidationException::withMessages(['invoice' => ['A cancelled invoice cannot receive payments.']]);
        }

        $amount = (int) $data['amount_minor'];
        $balance = (int) $invoice->total_minor - (int) $invoice->paid_minor;

        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount_minor' => ['The receipt amount must be greater than zero.']]);
        }

        if ($amount > $balance) {
            throw ValidationException::withMessages(['amount_minor' => ['The receipt exceeds the outstanding balance.']]);
        }

        return DB::connection('company')->transaction(function () use ($invoice, $data, $amount): SchoolFeeInvoice {
            $receipt = $invoice->receipts()->create([
                'receipt_no' => $this->numbering->allocate([
                    'numbering_type_key' => 'school.fee_receipt',
                    'document_type' => 'fee_receipt',
                ]),
                'paid_on' => $data['paid_on'] ?? now()->toDateString(),
                'amount_minor' => $amount,
                'method' => $data['method'] ?? null,
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => auth()->id(),
            ]);

            $this->ledger->post(self::SOURCE_RECEIPT, (int) $receipt->id, $this->companyId(), [
                ['account' => $this->settlementAccount($data['method'] ?? null), 'type' => 'D', 'amount' => $amount, 'narration' => 'Fee receipt '.$receipt->receipt_no],
                ['account' => self::RECEIVABLE_ACCOUNT, 'type' => 'C', 'amount' => $amount, 'narration' => 'Fee receivable'],
            ]);

            $paid = (int) $invoice->receipts()->sum('amount_minor');
            $invoice->forceFill([
                'paid_minor' => $paid,
                'status' => $paid >= (int) $invoice->total_minor
                    ? SchoolFeeInvoice::STATUS_PAID
                    : ($paid > 0 ? SchoolFeeInvoice::STATUS_PARTIAL : SchoolFeeInvoice::STATUS_UNPAID),
            ])->save();

            return $invoice->load(['student', 'structure.lines.feeHead', 'receipts']);
        });
    }

    public function cancel(SchoolFeeInvoice $invoice): SchoolFeeInvoice
    {
        if ($invoice->status === SchoolFeeInvoice::STATUS_CANCELLED) {
            return $invoice;
        }

        if ((int) $invoice->paid_minor > 0) {
            throw ValidationException::withMessages(['status' => ['An invoice with payments cannot be cancelled.']]);
        }

        return DB::connection('company')->transaction(function () use ($invoice): SchoolFeeInvoice {
            $total = (int) $invoice->total_minor;

            $invoice->forceFill([
                'status' => SchoolFeeInvoice::STATUS_CANCELLED,
                'cancelled_at' => now(),
            ])->save();

            if ($total > 0) {
                // Reverse the original invoice posting so the ledger no longer
                // shows the cancelled fee as receivable/income.
                $this->ledger->post(self::SOURCE_INVOICE_CANCELLED, (int) $invoice->id, $this->companyId(), [
                    ['account' => self::RECEIVABLE_ACCOUNT, 'type' => 'C', 'amount' => $total, 'narration' => 'Fee invoice cancelled'],
                    ['account' => self::INCOME_ACCOUNT, 'type' => 'D', 'amount' => $total, 'narration' => 'Fee income reversed'],
                ]);
            }

            return $invoice;
        });
    }

    private function companyId(): string
    {
        return (string) (config('tenant.company_id') ?? '');
    }

    /**
     * Bank/online/cheque receipts settle to the bank account; everything else
     * (cash) to cash-in-hand.
     */
    private function settlementAccount(?string $method): string
    {
        return in_array(
            strtolower((string) $method),
            ['bank', 'cheque', 'check', 'online', 'card', 'transfer'],
            true
        ) ? self::BANK_ACCOUNT : self::CASH_ACCOUNT;
    }
}
