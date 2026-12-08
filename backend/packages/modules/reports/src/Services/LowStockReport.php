<?php

declare(strict_types=1);

namespace Ibiz\Modules\Reports\Services;

use Illuminate\Support\Facades\DB;

/**
 * Low stock: `stock_masters` rows at or below their reorder level (with a
 * positive reorder level), joined to `items`, optionally scoped to a branch.
 * Quantities stay decimal(15,3); `shortage` = reorder_level - current_quantity.
 *
 * One joined query (no N+1). Company isolation is by database — this runs on
 * the `company` connection.
 */
class LowStockReport
{
    /**
     * @return array{
     *     rows: array<int, array{item_id: int, code: string|null, name: string, current_quantity: float, reorder_level: float, shortage: float}>,
     *     totals: array{count: int}
     * }
     */
    public function build(?int $branchId = null): array
    {
        $rows = DB::connection('company')
            ->table('stock_masters as sm')
            ->join('items as i', 'i.id', '=', 'sm.item_id')
            ->when($branchId !== null, fn ($q) => $q->where('sm.branch_id', $branchId))
            ->where('sm.reorder_level', '>', 0)
            ->whereColumn('sm.current_quantity', '<=', 'sm.reorder_level')
            ->orderBy('i.name')
            ->get([
                'sm.item_id as item_id',
                'i.code as code',
                'i.name as name',
                'sm.current_quantity as current_quantity',
                'sm.reorder_level as reorder_level',
            ])
            ->map(function ($row): array {
                $current = (float) $row->current_quantity;
                $reorder = (float) $row->reorder_level;

                return [
                    'item_id' => (int) $row->item_id,
                    'code' => $row->code,
                    'name' => (string) $row->name,
                    'current_quantity' => $current,
                    'reorder_level' => $reorder,
                    'shortage' => round($reorder - $current, 3),
                ];
            })
            ->all();

        return [
            'rows' => $rows,
            'totals' => [
                'count' => count($rows),
            ],
        ];
    }
}
