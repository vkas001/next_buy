<?php

declare(strict_types=1);

namespace Ibiz\Modules\Reports\Services;

use Illuminate\Support\Facades\DB;

/**
 * Profit & loss: income vs expense accounts over a period, net by natural side.
 *
 * Movement is aggregated straight off posted voucher lines in one GROUP BY on
 * the `company` connection (no N+1). Account nature is resolved through the
 * tenant chart of accounts, falling back to a code-prefix heuristic — see
 * {@see AccountNatureResolver}. All figures are integer minor units.
 */
class ProfitLossReport
{
    /**
     * @return array{
     *     from: string|null,
     *     to: string,
     *     currency_code: string,
     *     income: array<int, array{code: string|null, name: string, amount: int}>,
     *     expenses: array<int, array{code: string|null, name: string, amount: int}>,
     *     totals: array{income: int, expense: int, net: int}
     * }
     */
    public function build(?string $from = null, ?string $to = null): array
    {
        $to ??= now()->toDateString();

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

        $accounts = DB::connection('company')
            ->table('company_accounts')
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'alias', 'account_id']);

        $natures = (new AccountNatureResolver)->resolve($accounts);

        $income = [];
        $expenses = [];

        foreach ($accounts as $account) {
            $nature = $natures[(int) $account->id] ?? 'asset';
            if ($nature !== 'income' && $nature !== 'expense') {
                continue;
            }

            $period = $movement[$account->id] ?? null;
            $debit = (int) ($period->debit ?? 0);
            $credit = (int) ($period->credit ?? 0);

            // Income is credit-normal, expense is debit-normal: present each in
            // its natural direction (a negative value means a contra balance).
            $amount = $nature === 'income' ? $credit - $debit : $debit - $credit;
            if ($amount === 0) {
                continue;
            }

            $row = [
                'code' => $account->code,
                'name' => $account->alias ?? $account->code ?? '',
                'amount' => $amount,
            ];

            if ($nature === 'income') {
                $income[] = $row;
            } else {
                $expenses[] = $row;
            }
        }

        $totalIncome = array_sum(array_column($income, 'amount'));
        $totalExpense = array_sum(array_column($expenses, 'amount'));

        return [
            'from' => $from,
            'to' => $to,
            'currency_code' => $this->currencyCode(),
            'income' => $income,
            'expenses' => $expenses,
            'totals' => [
                'income' => $totalIncome,
                'expense' => $totalExpense,
                'net' => $totalIncome - $totalExpense,
            ],
        ];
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
