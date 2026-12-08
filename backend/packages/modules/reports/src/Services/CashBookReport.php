<?php

declare(strict_types=1);

namespace Ibiz\Modules\Reports\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Cash book: the day book restricted to the company's cash/bank accounts. All
 * figures are integer minor units.
 *
 * Heuristic (there is no cash/bank flag on `company_accounts`): an account is
 * treated as cash/bank when its `code` or `alias` contains "cash" or "bank",
 * case-insensitively. This matches the conventional codes/aliases (CASH, BNK,
 * "Cash in Hand", "Bank — Current") without a schema change; a chart that names
 * its accounts differently will need those accounts renamed (or this heuristic
 * extended).
 *
 * `opening` is the net cash/bank balance as-at `from` (explicit
 * `account_balances` + movement before `from`), as a net pair. `rows` mirror the
 * day book, but each voucher only carries its cash/bank lines. Company
 * isolation is by database — this runs on the `company` connection.
 */
class CashBookReport
{
    /**
     * @return array{
     *     from: string|null,
     *     to: string|null,
     *     opening: array{debit: int, credit: int},
     *     rows: array<int, array<string, mixed>>,
     *     totals: array{debit: int, credit: int}
     * }
     */
    public function build(?string $from = null, ?string $to = null): array
    {
        $to ??= now()->toDateString();

        $opening = $this->openingBalance($from);

        $lines = DB::connection('company')
            ->table('vouchers as v')
            ->join('voucher_details as vd', 'v.id', '=', 'vd.voucher_id')
            ->join('company_accounts as ca', 'ca.id', '=', 'vd.company_account_id')
            ->leftJoin('voucher_types as vt', 'vt.id', '=', 'v.voucher_type_id')
            ->when($from, fn ($q) => $q->where('v.date', '>=', $from))
            ->where('v.date', '<=', $to)
            ->where(function ($q): void {
                $this->applyCashBankFilter($q);
            })
            ->orderBy('v.date')
            ->orderBy('v.id')
            ->orderBy('vd.id')
            ->get([
                'v.id as voucher_id',
                'v.number as number',
                'v.date as date',
                'v.narration as narration',
                'vt.name as voucher_type_name',
                'vt.code as voucher_type_code',
                'ca.code as account_code',
                'ca.alias as account_name',
                'vd.type as type',
                'vd.amount as amount',
            ]);

        $rows = [];
        $totalDebit = 0;
        $totalCredit = 0;

        foreach ($lines as $line) {
            $voucherId = (int) $line->voucher_id;

            if (! isset($rows[$voucherId])) {
                $rows[$voucherId] = [
                    'voucher_id' => $voucherId,
                    'number' => (string) $line->number,
                    'date' => (string) $line->date,
                    'narration' => $line->narration,
                    'voucher_type' => $line->voucher_type_name ?? $line->voucher_type_code,
                    'total_debit' => 0,
                    'total_credit' => 0,
                    'lines' => [],
                ];
            }

            $amount = (int) ($line->amount ?? 0);
            $isDebit = $line->type === 'D';
            $debit = $isDebit ? $amount : 0;
            $credit = $isDebit ? 0 : $amount;

            $rows[$voucherId]['lines'][] = [
                'account_code' => $line->account_code,
                'account_name' => $line->account_name,
                'debit' => $debit,
                'credit' => $credit,
            ];
            $rows[$voucherId]['total_debit'] += $debit;
            $rows[$voucherId]['total_credit'] += $credit;

            $totalDebit += $debit;
            $totalCredit += $credit;
        }

        return [
            'from' => $from,
            'to' => $to,
            'opening' => $opening,
            'rows' => array_values($rows),
            'totals' => ['debit' => $totalDebit, 'credit' => $totalCredit],
        ];
    }

    /**
     * Net cash/bank opening as-at `from`: explicit opening balances + movement
     * strictly before `from`, summed across every cash/bank account. Returned as
     * a net pair so exactly one side is non-zero.
     *
     * @return array{debit: int, credit: int}
     */
    private function openingBalance(?string $from): array
    {
        $before = DB::connection('company')
            ->table('voucher_details as vd')
            ->join('vouchers as v', 'v.id', '=', 'vd.voucher_id')
            ->join('company_accounts as ca', 'ca.id', '=', 'vd.company_account_id')
            ->when($from, fn ($q) => $q->where('v.date', '<', $from))
            ->when(! $from, fn ($q) => $q->whereRaw('1 = 0'))
            ->where(function ($q): void {
                $this->applyCashBankFilter($q);
            })
            ->selectRaw('COALESCE(SUM(CASE WHEN vd.type = "D" THEN vd.amount ELSE 0 END), 0) as debit')
            ->selectRaw('COALESCE(SUM(CASE WHEN vd.type = "C" THEN vd.amount ELSE 0 END), 0) as credit')
            ->first();

        $explicit = DB::connection('company')
            ->table('account_balances as ab')
            ->join('company_accounts as ca', 'ca.id', '=', 'ab.company_account_id')
            ->where(function ($q): void {
                $this->applyCashBankFilter($q);
            })
            ->selectRaw('COALESCE(SUM(CASE WHEN ab.opening_balance_type = "D" THEN ab.opening_balance ELSE 0 END), 0) as debit')
            ->selectRaw('COALESCE(SUM(CASE WHEN ab.opening_balance_type = "C" THEN ab.opening_balance ELSE 0 END), 0) as credit')
            ->first();

        $net = ((int) ($explicit->debit ?? 0) + (int) ($before->debit ?? 0))
            - ((int) ($explicit->credit ?? 0) + (int) ($before->credit ?? 0));

        return $net >= 0
            ? ['debit' => $net, 'credit' => 0]
            : ['debit' => 0, 'credit' => -$net];
    }

    /**
     * Restrict a query aliasing `company_accounts` as `ca` to cash/bank rows.
     * The filter is applied inside a grouped `where` so it composes with the
     * date predicates.
     *
     * @param  Builder  $query
     */
    private function applyCashBankFilter($query): void
    {
        $query->whereRaw('LOWER(ca.code) LIKE ?', ['%cash%'])
            ->orWhereRaw('LOWER(ca.alias) LIKE ?', ['%cash%'])
            ->orWhereRaw('LOWER(ca.code) LIKE ?', ['%bank%'])
            ->orWhereRaw('LOWER(ca.alias) LIKE ?', ['%bank%']);
    }
}
