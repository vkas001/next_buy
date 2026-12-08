<?php

declare(strict_types=1);

namespace Ibiz\Modules\Reports\Services;

use Illuminate\Support\Facades\DB;

/**
 * Day book: every posted voucher in the period, in voucher-date order, with its
 * full set of debit/credit lines. All figures are integer minor units.
 *
 * The join is a single query; vouchers are grouped in PHP so the endpoint never
 * issues a per-voucher query (no N+1). Company isolation is by database — this
 * runs on the `company` connection.
 */
class DayBookReport
{
    /**
     * @return array{
     *     from: string|null,
     *     to: string|null,
     *     rows: array<int, array<string, mixed>>,
     *     totals: array{debit: int, credit: int}
     * }
     */
    public function build(?string $from = null, ?string $to = null): array
    {
        $to ??= now()->toDateString();

        $lines = DB::connection('company')
            ->table('vouchers as v')
            ->join('voucher_details as vd', 'v.id', '=', 'vd.voucher_id')
            ->leftJoin('company_accounts as ca', 'ca.id', '=', 'vd.company_account_id')
            ->leftJoin('voucher_types as vt', 'vt.id', '=', 'v.voucher_type_id')
            ->when($from, fn ($q) => $q->where('v.date', '>=', $from))
            ->where('v.date', '<=', $to)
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
            'rows' => array_values($rows),
            'totals' => ['debit' => $totalDebit, 'credit' => $totalCredit],
        ];
    }
}
