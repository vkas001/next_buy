<?php

declare(strict_types=1);

namespace Ibiz\Modules\Reports\Services;

use Illuminate\Support\Facades\DB;

/**
 * Account ledger: the opening balance (explicit `account_balances` + movement
 * before `from`) followed by every posted voucher line for one company account
 * in voucher-date order, carrying a running balance. All figures are integer
 * minor units.
 *
 * `balance` is signed: positive = debit, negative = credit. `opening` is a net
 * pair (only one side is non-zero). Company isolation is by database — this
 * runs on the `company` connection, and the lines+opening are fetched with a
 * handful of aggregate queries (no N+1).
 */
class LedgerReport
{
    /**
     * @return array{
     *     company_account_id: int,
     *     account: array{code: string|null, name: string}|null,
     *     from: string|null,
     *     to: string|null,
     *     opening: array{debit: int, credit: int},
     *     rows: array<int, array<string, mixed>>,
     *     totals: array{debit: int, credit: int}
     * }
     */
    public function build(int $companyAccountId, ?string $from = null, ?string $to = null): array
    {
        $to ??= now()->toDateString();

        $account = DB::connection('company')
            ->table('company_accounts')
            ->where('id', $companyAccountId)
            ->first(['id', 'code', 'alias']);

        $opening = $this->openingBalance($companyAccountId, $from, $this->fiscalYearId($from ?? $to));

        $lines = DB::connection('company')
            ->table('voucher_details as vd')
            ->join('vouchers as v', 'v.id', '=', 'vd.voucher_id')
            ->where('vd.company_account_id', $companyAccountId)
            ->when($from, fn ($q) => $q->where('v.date', '>=', $from))
            ->where('v.date', '<=', $to)
            ->orderBy('v.date')
            ->orderBy('v.id')
            ->orderBy('vd.id')
            ->get([
                'v.id as voucher_id',
                'v.number as number',
                'v.date as date',
                'v.reference as reference',
                'v.narration as voucher_narration',
                'vd.narration as line_narration',
                'vd.type as type',
                'vd.amount as amount',
            ]);

        $balance = $opening['debit'] - $opening['credit'];
        $rows = [];
        $totalDebit = 0;
        $totalCredit = 0;

        foreach ($lines as $line) {
            $amount = (int) ($line->amount ?? 0);
            $isDebit = $line->type === 'D';
            $debit = $isDebit ? $amount : 0;
            $credit = $isDebit ? 0 : $amount;
            $balance += $debit - $credit;

            $rows[] = [
                'voucher_id' => (int) $line->voucher_id,
                'number' => (string) $line->number,
                'date' => (string) $line->date,
                'narration' => $line->line_narration ?? $line->voucher_narration,
                'reference' => $line->reference,
                'debit' => $debit,
                'credit' => $credit,
                'balance' => $balance,
            ];

            $totalDebit += $debit;
            $totalCredit += $credit;
        }

        return [
            'company_account_id' => $companyAccountId,
            'account' => $account
                ? ['code' => $account->code, 'name' => $account->alias ?? $account->code]
                : null,
            'from' => $from,
            'to' => $to,
            'opening' => $opening,
            'rows' => $rows,
            'totals' => ['debit' => $totalDebit, 'credit' => $totalCredit],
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
     * Opening net for the account as-at `from`: explicit opening balances plus
     * every posted movement strictly before `from`. Returned as a net pair so
     * exactly one side is non-zero.
     *
     * @return array{debit: int, credit: int}
     */
    private function openingBalance(int $companyAccountId, ?string $from, ?int $fiscalYearId): array
    {
        $before = DB::connection('company')
            ->table('voucher_details as vd')
            ->join('vouchers as v', 'v.id', '=', 'vd.voucher_id')
            ->where('vd.company_account_id', $companyAccountId)
            ->when($from, fn ($q) => $q->where('v.date', '<', $from))
            ->when(! $from, fn ($q) => $q->whereRaw('1 = 0'))
            ->selectRaw('COALESCE(SUM(CASE WHEN vd.type = "D" THEN vd.amount ELSE 0 END), 0) as debit')
            ->selectRaw('COALESCE(SUM(CASE WHEN vd.type = "C" THEN vd.amount ELSE 0 END), 0) as credit')
            ->first();

        $explicit = DB::connection('company')
            ->table('account_balances')
            ->where('company_account_id', $companyAccountId)
            ->when($fiscalYearId, fn ($q) => $q->where('fiscal_year_id', $fiscalYearId))
            ->selectRaw('COALESCE(SUM(CASE WHEN opening_balance_type = "D" THEN opening_balance ELSE 0 END), 0) as debit')
            ->selectRaw('COALESCE(SUM(CASE WHEN opening_balance_type = "C" THEN opening_balance ELSE 0 END), 0) as credit')
            ->first();

        $net = ((int) ($explicit->debit ?? 0) + (int) ($before->debit ?? 0))
            - ((int) ($explicit->credit ?? 0) + (int) ($before->credit ?? 0));

        return $net >= 0
            ? ['debit' => $net, 'credit' => 0]
            : ['debit' => 0, 'credit' => -$net];
    }
}
