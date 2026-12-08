<?php

declare(strict_types=1);

namespace Ibiz\Modules\Reports\Services;

use Illuminate\Support\Facades\DB;

/**
 * Stock summary: per-item on-hand quantity, weighted average cost and value
 * from `stock_masters` (optionally scoped to a branch), ordered by item name.
 *
 * Quantities stay decimal(15,3); money (`average_cost`, `value`) is stored as
 * integer minor units. Aggregation is a single GROUP BY (no N+1).
 *
 * Company isolation is by database — this runs on the `company` connection.
 */
class StockSummaryReport
{
    /**
     * @return array{
     *     as_of: string,
     *     rows: array<int, array{item_id: int, code: string|null, name: string, quantity: float, average_cost: int, value: int}>,
     *     totals: array{quantity: float, value: int}
     * }
     */
    public function build(?int $branchId = null, bool $includeZeroStock = true): array
    {
        $rows = DB::connection('company')
            ->table('stock_masters as sm')
            ->join('items as i', 'i.id', '=', 'sm.item_id')
            ->when($branchId !== null, fn ($q) => $q->where('sm.branch_id', $branchId))
            ->groupBy('sm.item_id', 'i.code', 'i.name')
            ->orderBy('i.name')
            ->selectRaw('sm.item_id as item_id')
            ->selectRaw('i.code as code')
            ->selectRaw('i.name as name')
            ->selectRaw('COALESCE(SUM(sm.current_quantity), 0) as quantity')
            ->selectRaw('COALESCE(SUM(sm.current_quantity * sm.average_cost), 0) as total_value')
            ->when(! $includeZeroStock, fn ($q) => $q->havingRaw('COALESCE(SUM(sm.current_quantity), 0) <> 0'))
            ->get()
            ->map(function ($row): array {
                $quantity = (float) $row->quantity;
                $value = (int) round((float) $row->total_value);

                return [
                    'item_id' => (int) $row->item_id,
                    'code' => $row->code,
                    'name' => (string) $row->name,
                    'quantity' => $quantity,
                    'average_cost' => $quantity > 0 ? (int) round($value / $quantity) : 0,
                    'value' => $value,
                ];
            })
            ->all();

        return [
            'as_of' => now()->toDateString(),
            'rows' => $rows,
            'totals' => [
                'quantity' => array_sum(array_column($rows, 'quantity')),
                'value' => array_sum(array_column($rows, 'value')),
            ],
        ];
    }
}
