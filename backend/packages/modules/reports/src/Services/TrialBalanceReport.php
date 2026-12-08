<?php

declare(strict_types=1);

namespace Ibiz\Modules\Reports\Services;

use Illuminate\Support\Facades\DB;

/**
 * Trial balance: per company-account opening balance (as-at `from`) + period
 * debit/credit from posted vouchers, with a closing balance. All figures are
 * integer minor units; aggregation is a single GROUP BY (no N+1).
 *
 * Company isolation is by database — this runs on the `company` connection.
 */
class TrialBalanceReport
{
    /**
     * @return array{
     *     from: string|null,
     *     to: string|null,
     *     currency_code: string|null,
     *     rows: array<int, array<string, mixed>>,
     *     totals: array{opening_debit: int, opening_credit: int, period_debit: int, period_credit: int, closing_debit: int, closing_credit: int}
     * }
     */
    public function build(?string $from = null, ?string $to = null): array
    {
        $to ??= now()->toDateString();

        // Period movement from posted voucher lines (net by account).
        $movement = DB::connection('company')
            ->table('voucher_details as vd')
            ->join('vouchers as v', 'v.id', '=', 'vd.voucher_id')
            ->when($from, fn ($q) => $q->where('v.date', '>=', $from))
            ->where('v.date', '<=', $to)
            ->groupBy('vd.company_account_id')
            ->selectRaw('vd.company_account_id as account_id')
            ->selectRaw('COALESCE(SUM(CASE WHEN vd.type = "D" THEN vd.amount ELSE 0 END), 0) as debit')
            ->selectRaw('COALESCE(SUM(CASE WHEN vd.type = "C" THEN vd.amount ELSE 0 END), 0) as credit')
            ->get()
            ->keyBy('account_id');

        // Opening balance per account as-at `from` (opening + movement before from).
        // Explicit `account_balances` rows are scoped to the fiscal year that
        // contains the period anchor so multi-year rows cannot double-count.
        $opening = $this->openingBalances($from, $this->fiscalYearId($from ?? $to));

        $accounts = DB::connection('company')
            ->table('company_accounts as ca')
            ->where('ca.is_active', true)
            ->orderBy('ca.code')
            ->get(['ca.id', 'ca.code', 'ca.alias'])
            ->map(function ($account) use ($opening, $movement): array {
                $open = $opening[$account->id] ?? ['debit' => 0, 'credit' => 0];
                $period = $movement[$account->id] ?? null;
                $debit = (int) ($period->debit ?? 0);
                $credit = (int) ($period->credit ?? 0);

                $openingDebit = (int) $open['debit'];
                $openingCredit = (int) $open['credit'];

                $closingDebit = $openingDebit + $debit;
                $closingCredit = $openingCredit + $credit;

                // Net to a single column by natural side.
                $netDebit = max(0, $closingDebit - $closingCredit);
                $netCredit = max(0, $closingCredit - $closingDebit);

                return [
                    'company_account_id' => $account->id,
                    'code' => $account->code,
                    'name' => $account->alias ?? $account->code,
                    'opening_debit' => $openingDebit,
                    'opening_credit' => $openingCredit,
                    'period_debit' => $debit,
                    'period_credit' => $credit,
                    'closing_debit' => $netDebit,
                    'closing_credit' => $netCredit,
                ];
            })
            ->filter(fn (array $row): bool => ($row['opening_debit'] + $row['opening_credit'] + $row['period_debit'] + $row['period_credit']) !== 0)
            ->values()
            ->all();

        $totals = [
            'opening_debit' => array_sum(array_column($accounts, 'opening_debit')),
            'opening_credit' => array_sum(array_column($accounts, 'opening_credit')),
            'period_debit' => array_sum(array_column($accounts, 'period_debit')),
            'period_credit' => array_sum(array_column($accounts, 'period_credit')),
            'closing_debit' => array_sum(array_column($accounts, 'closing_debit')),
            'closing_credit' => array_sum(array_column($accounts, 'closing_credit')),
        ];

        return [
            'from' => $from,
            'to' => $to,
            'currency_code' => (string) (DB::connection('company')->table('company_currency_settings')->value('currency_code') ?? 'NPR'),
            'rows' => $accounts,
            'totals' => $totals,
        ];
    }

    /**
     * The fiscal year containing the period anchor (`from`, else `to`), or null
     * when the anchor is outside every configured fiscal year.
     */
    private function fiscalYearId(?string $anchor): ?int
    {
        if ($anchor === null) {
            return null;
        }

        $id = DB::connection('company')
            ->table('fiscal_years')
            ->where('start_date', '<=', $anchor)
            ->where('end_date', '>=', $anchor)
            ->value('id');

        return $id !== null ? (int) $id : null;
    }

    /**
     * Opening net per company-account as-at `from`.
     *
     * @return array<int, array{debit: int, credit: int}>
     */
    private function openingBalances(?string $from, ?int $fiscalYearId): array
    {
        // Net movement before `from`.
        $before = DB::connection('company')
            ->table('voucher_details as vd')
            ->join('vouchers as v', 'v.id', '=', 'vd.voucher_id')
            ->when($from, fn ($q) => $q->where('v.date', '<', $from))
            ->when(! $from, fn ($q) => $q->whereRaw('1 = 0'))
            ->groupBy('vd.company_account_id')
            ->selectRaw('vd.company_account_id as account_id')
            ->selectRaw('COALESCE(SUM(CASE WHEN vd.type = "D" THEN vd.amount ELSE 0 END), 0) as debit')
            ->selectRaw('COALESCE(SUM(CASE WHEN vd.type = "C" THEN vd.amount ELSE 0 END), 0) as credit')
            ->get()
            ->keyBy('account_id');

        // Explicit opening balances (account_balances.opening_balance).
        $explicit = DB::connection('company')
            ->table('account_balances')
            ->when($fiscalYearId, fn ($q) => $q->where('fiscal_year_id', $fiscalYearId))
            ->groupBy('company_account_id')
            ->selectRaw('company_account_id as account_id')
            ->selectRaw('COALESCE(SUM(CASE WHEN opening_balance_type = "D" THEN opening_balance ELSE 0 END), 0) as debit')
            ->selectRaw('COALESCE(SUM(CASE WHEN opening_balance_type = "C" THEN opening_balance ELSE 0 END), 0) as credit')
            ->get()
            ->keyBy('account_id');

        $result = [];
        foreach ($before as $id => $row) {
            $result[$id] = ['debit' => (int) $row->debit, 'credit' => (int) $row->credit];
        }
        foreach ($explicit as $id => $row) {
            $existing = $result[$id] ?? ['debit' => 0, 'credit' => 0];
            $result[$id] = [
                'debit' => $existing['debit'] + (int) $row->debit,
                'credit' => $existing['credit'] + (int) $row->credit,
            ];
        }

        return $result;
    }
}
