<?php

declare(strict_types=1);

namespace Ibiz\Modules\Reports\Services;

use Illuminate\Support\Facades\DB;

/**
 * Stock ledger: every `stock_transactions` row for one item within a date
 * range, ordered by transaction date then id, carrying the running
 * `balance_quantity`. `unit_cost` is integer minor units; quantities stay
 * decimal(15,3). One indexed query (no N+1).
 *
 * Company isolation is by database — this runs on the `company` connection.
 */
class StockLedgerReport
{
    /**
     * @return array{
     *     item_id: int,
     *     from: string|null,
     *     to: string|null,
     *     rows: array<int, array{date: string|null, transaction_number: string, reference_type: string, reference_number: string|null, quantity_in: float, quantity_out: float, unit_cost: int, balance_quantity: float, narration: string|null}>,
     *     totals: array{in: float, out: float}
     * }
     */
    public function build(int $itemId, ?string $from = null, ?string $to = null): array
    {
        $rows = DB::connection('company')
            ->table('stock_transactions')
            ->where('item_id', $itemId)
            ->when($from, fn ($q) => $q->whereDate('transaction_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('transaction_date', '<=', $to))
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->get([
                'transaction_number',
                'reference_type',
                'reference_number',
                'quantity_in',
                'quantity_out',
                'unit_cost',
                'balance_quantity',
                'narration',
                'transaction_date',
                'movement_date_en',
            ])
            ->map(fn ($row): array => [
                'date' => $row->movement_date_en
                    ?: ($row->transaction_date ? substr((string) $row->transaction_date, 0, 10) : null),
                'transaction_number' => (string) $row->transaction_number,
                'reference_type' => (string) $row->reference_type,
                'reference_number' => $row->reference_number,
                'quantity_in' => (float) $row->quantity_in,
                'quantity_out' => (float) $row->quantity_out,
                'unit_cost' => (int) $row->unit_cost,
                'balance_quantity' => (float) $row->balance_quantity,
                'narration' => $row->narration,
            ])
            ->all();

        return [
            'item_id' => $itemId,
            'from' => $from,
            'to' => $to,
            'rows' => $rows,
            'totals' => [
                'in' => array_sum(array_column($rows, 'quantity_in')),
                'out' => array_sum(array_column($rows, 'quantity_out')),
            ],
        ];
    }
}
