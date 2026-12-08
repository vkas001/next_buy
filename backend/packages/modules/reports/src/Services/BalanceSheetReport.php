<?php

declare(strict_types=1);

namespace Ibiz\Modules\Reports\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Balance sheet as-at a date: assets, liabilities and equity from closing
 * balances (explicit `account_balances` opening balances + all posted voucher
 * movement up to `to`), net by natural side and aggregated in a single GROUP BY
 * per source (no N+1). All figures are integer minor units.
 *
 * The sheet balances for any balanced ledger: income/expense closing balances
 * are not shown as sections, instead their net (income − expense) is folded into
 * equity as "Current Period Earnings", preserving assets = liabilities + equity.
 */
class BalanceSheetReport
{
    /**
     * @return array{
     *     to: string,
     *     currency_code: string,
     *     assets: array<int, array{code: string|null, name: string, amount: int}>,
     *     liabilities: array<int, array{code: string|null, name: string, amount: int}>,
     *     equity: array<int, array{code: string|null, name: string, amount: int}>,
     *     totals: array{assets: int, liabilities: int, equity: int, liabilities_and_equity: int}
     * }
     */
    public function build(?string $to = null): array
    {
        $to ??= now()->toDateString();

        $opening = $this->openingBalances();
        $movement = $this->movementUpTo($to);

        $accounts = DB::connection('company')
            ->table('company_accounts')
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'alias', 'account_id']);

        $natures = (new AccountNatureResolver)->resolve($accounts);

        $assets = [];
        $liabilities = [];
        $equity = [];
        $totalIncome = 0;
        $totalExpense = 0;

        foreach ($accounts as $account) {
            $id = (int) $account->id;

            $open = $opening[$id] ?? ['debit' => 0, 'credit' => 0];
            $period = $movement[$id] ?? null;

            $debit = (int) $open['debit'] + (int) ($period->debit ?? 0);
            $credit = (int) $open['credit'] + (int) ($period->credit ?? 0);

            $nature = $natures[$id] ?? 'asset';
            $row = [
                'code' => $account->code,
                'name' => $account->alias ?? $account->code ?? '',
            ];

            switch ($nature) {
                case 'income':
                    $totalIncome += $credit - $debit;
                    break;
                case 'expense':
                    $totalExpense += $debit - $credit;
                    break;
                case 'liability':
                    $amount = $credit - $debit;
                    if ($amount !== 0) {
                        $liabilities[] = $row + ['amount' => $amount];
                    }
                    break;
                case 'equity':
                    $amount = $credit - $debit;
                    if ($amount !== 0) {
                        $equity[] = $row + ['amount' => $amount];
                    }
                    break;
                default: // asset
                    $amount = $debit - $credit;
                    if ($amount !== 0) {
                        $assets[] = $row + ['amount' => $amount];
                    }
                    break;
            }
        }

        // Fold the period result into equity so the sheet balances.
        $netProfit = $totalIncome - $totalExpense;
        if ($netProfit !== 0) {
            $equity[] = ['code' => null, 'name' => 'Current Period Earnings', 'amount' => $netProfit];
        }

        $totalAssets = array_sum(array_column($assets, 'amount'));
        $totalLiabilities = array_sum(array_column($liabilities, 'amount'));
        $totalEquity = array_sum(array_column($equity, 'amount'));

        return [
            'to' => $to,
            'currency_code' => $this->currencyCode(),
            'assets' => $assets,
            'liabilities' => $liabilities,
            'equity' => $equity,
            'totals' => [
                'assets' => $totalAssets,
                'liabilities' => $totalLiabilities,
                'equity' => $totalEquity,
                'liabilities_and_equity' => $totalLiabilities + $totalEquity,
            ],
        ];
    }

    /**
     * Explicit opening balance per company-account, net by side.
     *
     * @return array<int, array{debit: int, credit: int}>
     */
    private function openingBalances(): array
    {
        return DB::connection('company')
            ->table('account_balances')
            ->groupBy('company_account_id')
            ->selectRaw('company_account_id as account_id')
            ->selectRaw('COALESCE(SUM(CASE WHEN opening_balance_type = "D" THEN opening_balance ELSE 0 END), 0) as debit')
            ->selectRaw('COALESCE(SUM(CASE WHEN opening_balance_type = "C" THEN opening_balance ELSE 0 END), 0) as credit')
            ->get()
            ->mapWithKeys(fn ($row): array => [
                (int) $row->account_id => ['debit' => (int) $row->debit, 'credit' => (int) $row->credit],
            ])
            ->all();
    }

    /**
     * Posted voucher movement up to and including `to`, net by side.
     *
     * @return Collection<int, object>
     */
    private function movementUpTo(string $to): Collection
    {
        return DB::connection('company')
            ->table('voucher_details as vd')
            ->join('vouchers as v', 'v.id', '=', 'vd.voucher_id')
            ->where('v.date', '<=', $to)
            ->groupBy('vd.company_account_id')
            ->selectRaw('vd.company_account_id as account_id')
            ->selectRaw('COALESCE(SUM(CASE WHEN vd.type = "D" THEN vd.amount ELSE 0 END), 0) as debit')
            ->selectRaw('COALESCE(SUM(CASE WHEN vd.type = "C" THEN vd.amount ELSE 0 END), 0) as credit')
            ->get()
            ->keyBy('account_id');
    }

    /**
     * Base currency code for the company (falls back to NPR when unset).
     */
    private function currencyCode(): string
    {
        $code = DB::connection('company')->table('currencies')->orderBy('id')->value('code');

        return is_string($code) && $code !== '' ? $code : 'NPR';
    }
}
