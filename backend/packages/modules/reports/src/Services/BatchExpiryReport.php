<?php

declare(strict_types=1);

namespace Ibiz\Modules\Reports\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Batch / expiry report: active (or all) stock batches with remaining quantity,
 * unit cost, value and days-to-expiry, optionally limited to batches expiring
 * within N days. Runs on the `company` connection.
 */
class BatchExpiryReport
{
    /**
     * @return array{
     *     as_of: string,
     *     within_days: int|null,
     *     rows: array<int, array<string, mixed>>,
     *     totals: array{quantity: float, value: int, expiring: int}
     * }
     */
    public function build(?int $branchId = null, ?int $withinDays = null, bool $includeDepleted = false): array
    {
        $today = now()->startOfDay();

        $query = DB::connection('company')
            ->table('stock_batches as sb')
            ->join('items as i', 'i.id', '=', 'sb.item_id')
            ->when($branchId !== null, fn ($q) => $q->where('sb.branch_id', $branchId))
            ->when(! $includeDepleted, fn ($q) => $q->where('sb.status', 'active'))
            ->orderByRaw('sb.expiry_date IS NULL')
            ->orderBy('sb.expiry_date')
            ->orderBy('sb.id')
            ->selectRaw('sb.id as id')
            ->selectRaw('sb.batch_number as batch_number')
            ->selectRaw('sb.item_id as item_id')
            ->selectRaw('i.name as item_name')
            ->selectRaw('sb.branch_id as branch_id')
            ->selectRaw('sb.expiry_date as expiry_date')
            ->selectRaw('sb.current_quantity as quantity')
            ->selectRaw('sb.unit_cost as unit_cost')
            ->selectRaw('sb.status as status');

        $rows = $query->get()
            ->map(function ($row) use ($today): array {
                $quantity = (float) $row->quantity;
                $unitCost = (int) $row->unit_cost;
                $daysToExpiry = $row->expiry_date !== null
                    ? (int) $today->diffInDays(CarbonImmutable::parse($row->expiry_date), false)
                    : null;

                return [
                    'id' => (int) $row->id,
                    'batch_number' => $row->batch_number,
                    'item_id' => (int) $row->item_id,
                    'item_name' => (string) $row->item_name,
                    'branch_id' => $row->branch_id !== null ? (int) $row->branch_id : null,
                    'expiry_date' => $row->expiry_date,
                    'days_to_expiry' => $daysToExpiry,
                    'quantity' => $quantity,
                    'unit_cost' => $unitCost,
                    'value' => (int) round($quantity * $unitCost),
                    'status' => $row->status,
                ];
            })
            ->when($withinDays !== null, fn ($collection) => $collection->filter(
                fn (array $row): bool => $row['days_to_expiry'] !== null && $row['days_to_expiry'] <= $withinDays
            ))
            ->values()
            ->all();

        return [
            'as_of' => now()->toDateString(),
            'within_days' => $withinDays,
            'rows' => $rows,
            'totals' => [
                'quantity' => array_sum(array_column($rows, 'quantity')),
                'value' => array_sum(array_column($rows, 'value')),
                'expiring' => count($rows),
            ],
        ];
    }
}
