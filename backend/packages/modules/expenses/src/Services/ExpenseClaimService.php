<?php

declare(strict_types=1);

namespace Ibiz\Modules\Expenses\Services;

use Ibiz\Contracts\Interfaces\PostTransaction;
use Ibiz\Modules\Expenses\Models\ExpClaim;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Employee expense claim engine: create claims from lines, run the single-level
 * approval chain (draft → submitted → approved|rejected → paid) and post the
 * ledger effect on approval and payout.
 *
 * Composition (Plan §6.1): money reaches the shared ledger through the
 * {@see PostTransaction} seam — no parallel ledger. Money is integer minor units
 * (R58); the claim total is always recomputed server-side from its lines.
 *
 * Account mapping (existing chart accounts, see CompanyAccountingBootstrapService):
 *  - expense account   → `PURCHASE` ("Purchase Account", expense/debit nature).
 *    There is no dedicated expense ledger account in the seeded chart yet, so a
 *    general expense debit reuses it (a dedicated EMPLOYEE_EXPENSE account is a
 *    follow-up).
 *  - reimbursement payable → `SUNDRY_CREDITORS` (credit).
 *  - payout                → `CASH` (credit).
 */
final class ExpenseClaimService
{
    /** Existing chart account: "Purchase Account" (code PURCHASE, balance D). */
    private const EXPENSE_ACCOUNT = 'PURCHASE';

    /** Existing chart account: "Sundry Creditors" (code SUNDRY_CREDITORS, balance C). */
    private const PAYABLE_ACCOUNT = 'SUNDRY_CREDITORS';

    /** Existing chart account: "Cash Account" (code CASH, balance D). */
    private const CASH_ACCOUNT = 'CASH';

    private const SOURCE_CLAIM = 'exp_claim';

    private const SOURCE_PAYOUT = 'exp_claim_payout';

    public function __construct(
        private readonly PostTransaction $ledger,
    ) {}

    /**
     * Create a draft claim with its lines; the total is the sum of line amounts.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): ExpClaim
    {
        return DB::connection('company')->transaction(function () use ($data): ExpClaim {
            /** @var array<int, array<string, mixed>> $lines */
            $lines = $data['lines'] ?? [];

            $claim = new ExpClaim;
            $claim->fill([
                'employee_id' => $data['employee_id'] ?? null,
                'category' => $data['category'] ?? null,
                'notes' => $data['notes'] ?? null,
                'receipts' => $data['receipts'] ?? null,
                'amount_minor' => array_sum(array_map(
                    static fn (array $line): int => (int) ($line['amount_minor'] ?? 0),
                    $lines,
                )),
                'status' => ExpClaim::STATUS_DRAFT,
            ]);
            $claim->claim_no = $this->nextClaimNo();
            $claim->save();

            foreach ($lines as $line) {
                $claim->lines()->create([
                    'description' => (string) ($line['description'] ?? ''),
                    'category' => $line['category'] ?? null,
                    'amount_minor' => (int) ($line['amount_minor'] ?? 0),
                    'expense_date' => $line['expense_date'] ?? null,
                    'receipt' => $line['receipt'] ?? null,
                ]);
            }

            return $claim->refresh()->load('lines');
        });
    }

    /**
     * Move a draft claim to `submitted`.
     */
    public function submit(ExpClaim $claim): ExpClaim
    {
        $this->assertStatus($claim, [ExpClaim::STATUS_DRAFT], 'submit');

        return DB::connection('company')->transaction(function () use ($claim): ExpClaim {
            $claim->status = ExpClaim::STATUS_SUBMITTED;
            $claim->submitted_at = now();
            $claim->save();

            return $claim->refresh();
        });
    }

    /**
     * Approve a submitted claim and post DR expense / CR reimbursement payable.
     * Idempotent: a claim already approved returns unchanged.
     */
    public function approve(ExpClaim $claim): ExpClaim
    {
        if ($claim->status === ExpClaim::STATUS_APPROVED) {
            return $claim;
        }

        $this->assertStatus($claim, [ExpClaim::STATUS_SUBMITTED], 'approve');

        return DB::connection('company')->transaction(function () use ($claim): ExpClaim {
            $amount = (int) $claim->amount_minor;

            if ($amount > 0) {
                $transaction = $this->ledger->post(
                    self::SOURCE_CLAIM,
                    (int) $claim->id,
                    $this->companyId(),
                    [
                        ['account' => self::EXPENSE_ACCOUNT, 'type' => 'D', 'amount' => $amount, 'narration' => 'Expense claim '.$claim->claim_no],
                        ['account' => self::PAYABLE_ACCOUNT, 'type' => 'C', 'amount' => $amount, 'narration' => 'Expense reimbursement payable'],
                    ],
                );

                if (isset($transaction->amounts['voucher_id'])) {
                    $claim->voucher_id = (int) $transaction->amounts['voucher_id'];
                }
            }

            $claim->status = ExpClaim::STATUS_APPROVED;
            $claim->approved_by = auth()->id() ? (int) auth()->id() : null;
            $claim->approved_at = now();
            $claim->save();

            return $claim->refresh();
        });
    }

    /**
     * Reject a submitted claim.
     */
    public function reject(ExpClaim $claim, string $reason): ExpClaim
    {
        $this->assertStatus($claim, [ExpClaim::STATUS_SUBMITTED], 'reject');

        return DB::connection('company')->transaction(function () use ($claim, $reason): ExpClaim {
            $claim->status = ExpClaim::STATUS_REJECTED;
            $claim->rejected_at = now();
            $claim->rejection_reason = $reason;
            $claim->save();

            return $claim->refresh();
        });
    }

    /**
     * Pay an approved claim and post DR reimbursement payable / CR cash.
     * Idempotent: a claim already paid returns unchanged.
     */
    public function pay(ExpClaim $claim): ExpClaim
    {
        if ($claim->status === ExpClaim::STATUS_PAID) {
            return $claim;
        }

        $this->assertStatus($claim, [ExpClaim::STATUS_APPROVED], 'pay');

        return DB::connection('company')->transaction(function () use ($claim): ExpClaim {
            $amount = (int) $claim->amount_minor;

            if ($amount > 0) {
                $transaction = $this->ledger->post(
                    self::SOURCE_PAYOUT,
                    (int) $claim->id,
                    $this->companyId(),
                    [
                        ['account' => self::PAYABLE_ACCOUNT, 'type' => 'D', 'amount' => $amount, 'narration' => 'Expense claim payout '.$claim->claim_no],
                        ['account' => self::CASH_ACCOUNT, 'type' => 'C', 'amount' => $amount, 'narration' => 'Expense reimbursement paid'],
                    ],
                );

                if (isset($transaction->amounts['voucher_id'])) {
                    $claim->payout_voucher_id = (int) $transaction->amounts['voucher_id'];
                }
            }

            $claim->status = ExpClaim::STATUS_PAID;
            $claim->paid_at = now();
            $claim->save();

            return $claim->refresh();
        });
    }

    /**
     * @param  array<int, string>  $allowed
     */
    private function assertStatus(ExpClaim $claim, array $allowed, string $action): void
    {
        if (! in_array($claim->status, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => ["Cannot {$action} a claim in status [{$claim->status}]."],
            ]);
        }
    }

    private function companyId(): string
    {
        return (string) (config('tenant.company_id') ?? '');
    }

    /**
     * Sequential per-day claim number: `EXP-{YYMMDD}{NNNNN}`, retried until
     * unique. Called inside the create transaction.
     */
    private function nextClaimNo(): string
    {
        $prefix = 'EXP-'.now()->format('ymd');

        $sequence = ExpClaim::withTrashed()
            ->where('claim_no', 'like', $prefix.'%')
            ->count();

        do {
            $sequence++;
            $candidate = $prefix.str_pad((string) $sequence, 5, '0', STR_PAD_LEFT);
        } while (ExpClaim::withTrashed()->where('claim_no', $candidate)->exists());

        return $candidate;
    }
}
