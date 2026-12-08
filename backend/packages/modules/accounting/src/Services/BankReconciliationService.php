<?php

declare(strict_types=1);

namespace Ibiz\Modules\Accounting\Services;

use Ibiz\Modules\Accounting\Models\BankReconciliation;
use Ibiz\Modules\Accounting\Models\BankReconciliationLine;
use Ibiz\Modules\Accounting\Models\Voucher\VoucherDetail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Bank reconciliation (workstream S9): read-only matching of imported bank
 * statement lines against the existing cash/bank ledger (`voucher_details` on
 * the reconciled company-account). Never writes to the journal.
 *
 * Amounts are signed integer minor units: positive = money into the account
 * (a ledger debit), negative = money out (a ledger credit).
 */
final class BankReconciliationService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?int $userId = null): BankReconciliation
    {
        return DB::transaction(function () use ($data): BankReconciliation {
            $reconciliation = BankReconciliation::query()->create([
                'company_account_id' => (int) $data['company_account_id'],
                'bank_account_id' => isset($data['bank_account_id']) ? (int) $data['bank_account_id'] : null,
                'statement_start_date' => $data['statement_start_date'],
                'statement_end_date' => $data['statement_end_date'],
                'opening_balance' => (int) ($data['opening_balance'] ?? 0),
                'closing_balance' => (int) ($data['closing_balance'] ?? 0),
                'status' => BankReconciliation::STATUS_DRAFT,
                'notes' => $data['notes'] ?? null,
            ]);

            if (! empty($data['lines'])) {
                $this->importLines($reconciliation, $data['lines'], (int) ($data['factor'] ?? 100));
            }

            return $reconciliation->load('lines');
        });
    }

    /**
     * Import statement lines (CSV-parsed or JSON rows). Returns the count added.
     *
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function importLines(BankReconciliation $reconciliation, array $lines, int $factor = 100): int
    {
        if ($reconciliation->isCompleted()) {
            throw new InvalidArgumentException('Reconciliation is completed.');
        }

        $factor = max(1, $factor);
        $rows = [];

        foreach ($lines as $line) {
            $minor = $this->toMinorUnits($line, $factor);

            if ($minor === null) {
                continue;
            }

            $rows[] = [
                'bank_reconciliation_id' => $reconciliation->id,
                'statement_date' => $line['date'] ?? $line['statement_date'] ?? null,
                'description' => $line['description'] ?? null,
                'reference' => $line['reference'] ?? null,
                'amount_minor' => $minor,
                'company_account_id' => null,
                'voucher_detail_id' => null,
                'match_type' => null,
                'matched_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        if ($rows !== []) {
            BankReconciliationLine::query()->insert($rows);
        }

        return count($rows);
    }

    /**
     * Match every unmatched statement line to an unclaimed ledger line on the
     * same account within the period, by signed amount (same date preferred).
     * Returns the number of lines matched.
     */
    public function autoMatch(BankReconciliation $reconciliation): int
    {
        if ($reconciliation->isCompleted()) {
            throw new InvalidArgumentException('Reconciliation is completed.');
        }

        $lines = $reconciliation->lines()
            ->whereNull('voucher_detail_id')
            ->orderBy('statement_date')
            ->orderBy('id')
            ->get();

        if ($lines->isEmpty()) {
            return 0;
        }

        $claimed = $reconciliation->lines()
            ->whereNotNull('voucher_detail_id')
            ->pluck('voucher_detail_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $available = $this->ledgerDetails($reconciliation)
            ->get()
            ->reject(fn ($detail): bool => in_array((int) $detail->id, $claimed, true));

        $buckets = [];
        foreach ($available as $detail) {
            $buckets[(int) $detail->signed][] = $detail;
        }

        $matched = 0;

        foreach ($lines as $line) {
            $amount = (int) $line->amount_minor;

            if (empty($buckets[$amount])) {
                continue;
            }

            $index = $this->pickDetailIndex($buckets[$amount], $line->statement_date?->toDateString());
            $detail = $buckets[$amount][$index];
            array_splice($buckets[$amount], $index, 1);

            $this->applyMatch($line, (int) $detail->id, (int) $reconciliation->company_account_id, BankReconciliationLine::MATCH_AUTO);
            $matched++;
        }

        if ($matched > 0) {
            $this->touchStatus($reconciliation);
        }

        return $matched;
    }

    public function matchLine(BankReconciliation $reconciliation, BankReconciliationLine $line, int $voucherDetailId): BankReconciliationLine
    {
        if ((int) $line->bank_reconciliation_id !== (int) $reconciliation->id) {
            throw new InvalidArgumentException('Line does not belong to this reconciliation.');
        }

        if ($reconciliation->isCompleted()) {
            throw new InvalidArgumentException('Reconciliation is completed.');
        }

        $detail = $this->ledgerDetails($reconciliation)->where('voucher_details.id', $voucherDetailId)->first();

        if ($detail === null) {
            throw new InvalidArgumentException('Ledger line is not on this account within the statement period.');
        }

        if ((int) $detail->signed !== (int) $line->amount_minor) {
            throw new InvalidArgumentException('Statement amount does not match the ledger line.');
        }

        $alreadyMatched = $reconciliation->lines()
            ->where('voucher_detail_id', $voucherDetailId)
            ->whereKeyNot($line->getKey())
            ->exists();

        if ($alreadyMatched) {
            throw new InvalidArgumentException('Ledger line is already matched to another statement line.');
        }

        $this->applyMatch($line, $voucherDetailId, (int) $reconciliation->company_account_id, BankReconciliationLine::MATCH_MANUAL);
        $this->touchStatus($reconciliation);

        return $line->refresh();
    }

    public function unmatchLine(BankReconciliationLine $line): BankReconciliationLine
    {
        $line->forceFill([
            'voucher_detail_id' => null,
            'company_account_id' => null,
            'match_type' => null,
            'matched_at' => null,
        ])->save();

        return $line->refresh();
    }

    public function complete(BankReconciliation $reconciliation, ?int $userId = null): BankReconciliation
    {
        $reconciliation->forceFill([
            'status' => BankReconciliation::STATUS_COMPLETED,
            'completed_by' => $userId,
            'completed_at' => now(),
        ])->save();

        return $reconciliation->load('lines');
    }

    /**
     * Reconciliation statement: book balance vs statement balance plus the
     * outstanding (unmatched) items on each side.
     *
     * @return array<string, mixed>
     */
    public function statement(BankReconciliation $reconciliation): array
    {
        $lines = $reconciliation->lines()->orderBy('statement_date')->orderBy('id')->get();
        $statementMovement = (int) $lines->sum('amount_minor');

        $details = $this->ledgerDetails($reconciliation)->get();
        $bookMovement = (int) $details->sum('signed');

        $matchedDetailIds = $lines->whereNotNull('voucher_detail_id')
            ->pluck('voucher_detail_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $outstandingBook = $details
            ->reject(fn ($detail): bool => in_array((int) $detail->id, $matchedDetailIds, true))
            ->values();

        $outstandingStatement = $lines->whereNull('voucher_detail_id')->values();

        $bookBalance = (int) $reconciliation->opening_balance + $bookMovement;
        $statementBalance = (int) $reconciliation->closing_balance;
        $difference = $bookBalance - $statementBalance;

        return [
            'reconciliation_id' => (int) $reconciliation->id,
            'company_account_id' => (int) $reconciliation->company_account_id,
            'statement_start_date' => $reconciliation->statement_start_date?->toDateString(),
            'statement_end_date' => $reconciliation->statement_end_date?->toDateString(),
            'opening_balance' => (int) $reconciliation->opening_balance,
            'closing_balance' => (int) $reconciliation->closing_balance,
            'statement_movement' => $statementMovement,
            'statement_balance' => $statementBalance,
            'book_movement' => $bookMovement,
            'book_balance' => $bookBalance,
            'difference' => $difference,
            'total_lines' => $lines->count(),
            'matched_lines' => $lines->whereNotNull('voucher_detail_id')->count(),
            'unmatched_statement_lines' => $outstandingStatement->map(fn ($line): array => [
                'id' => (int) $line->id,
                'statement_date' => $line->statement_date?->toDateString(),
                'description' => $line->description,
                'reference' => $line->reference,
                'amount_minor' => (int) $line->amount_minor,
            ])->all(),
            'unmatched_book_lines' => $outstandingBook->map(fn ($detail): array => [
                'voucher_detail_id' => (int) $detail->id,
                'voucher_id' => (int) $detail->voucher_id,
                'voucher_number' => $detail->voucher_number,
                'date' => $detail->voucher_date,
                'amount_minor' => (int) $detail->signed,
            ])->all(),
            'is_reconciled' => $difference === 0
                && $outstandingStatement->isEmpty()
                && $outstandingBook->isEmpty(),
        ];
    }

    /**
     * Ledger lines on the reconciled account within the statement period, with
     * a signed `signed` column (D = +amount, C = -amount). Read-only.
     */
    private function ledgerDetails(BankReconciliation $reconciliation): Builder
    {
        $signed = "CASE WHEN voucher_details.type = 'D' THEN voucher_details.amount ELSE -voucher_details.amount END";

        return VoucherDetail::query()
            ->join('vouchers', 'vouchers.id', '=', 'voucher_details.voucher_id')
            ->where('voucher_details.company_account_id', (int) $reconciliation->company_account_id)
            ->whereDate('vouchers.date', '>=', $reconciliation->statement_start_date)
            ->whereDate('vouchers.date', '<=', $reconciliation->statement_end_date)
            ->select([
                'voucher_details.id',
                'voucher_details.voucher_id',
                'voucher_details.company_account_id',
                'voucher_details.type',
                'voucher_details.amount',
                'vouchers.number as voucher_number',
                'vouchers.date as voucher_date',
                DB::raw($signed.' as signed'),
            ]);
    }

    /**
     * @param  array<int, mixed>  $candidates
     */
    private function pickDetailIndex(array $candidates, ?string $preferredDate): int
    {
        foreach ($candidates as $index => $candidate) {
            if ($preferredDate !== null && (string) $candidate->voucher_date === $preferredDate) {
                return $index;
            }
        }

        return (int) array_key_first($candidates);
    }

    private function applyMatch(BankReconciliationLine $line, int $voucherDetailId, int $companyAccountId, string $matchType): void
    {
        $line->forceFill([
            'voucher_detail_id' => $voucherDetailId,
            'company_account_id' => $companyAccountId,
            'match_type' => $matchType,
            'matched_at' => now(),
        ])->save();
    }

    private function touchStatus(BankReconciliation $reconciliation): void
    {
        if ($reconciliation->status === BankReconciliation::STATUS_DRAFT) {
            $reconciliation->forceFill(['status' => BankReconciliation::STATUS_IN_PROGRESS])->save();
        }
    }

    /**
     * Convert an imported line to signed integer minor units. Prefers an exact
     * `amount_minor`; otherwise parses the major-unit `amount` string exactly
     * (no float) at the factor's scale.
     *
     * @param  array<string, mixed>  $line
     */
    private function toMinorUnits(array $line, int $factor): ?int
    {
        $minor = $line['amount_minor'] ?? null;

        if ($minor !== null && $minor !== '') {
            return (int) $minor;
        }

        $amount = $line['amount'] ?? null;

        if ($amount === null || $amount === '') {
            return null;
        }

        $value = trim((string) $amount);
        $negative = str_starts_with($value, '-');
        $value = ltrim($value, '+-');

        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $scale = strlen((string) $factor) - 1;
        $fraction = substr(str_pad($fraction, $scale, '0'), 0, $scale);

        $digits = (string) ((int) ($whole === '' ? '0' : $whole)).$fraction;

        return $negative ? -(int) $digits : (int) $digits;
    }
}
