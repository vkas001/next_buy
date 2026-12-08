<?php

declare(strict_types=1);

namespace Ibiz\Modules\Reports\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Inventory turnover / deadstock / slow-moving, read-only over
 * `stock_transactions` (movement + COGS) and `stock_masters` (on-hand value).
 *
 * Per item over the period (`from` defaults to one year before `to`):
 *   cogs              = SUM(quantity_out * unit_cost)  (confirmed movements)
 *   inventory_value   = SUM(current_quantity * average_cost)
 *   net_movement_value= SUM(quantity_in * unit_cost) - cogs
 *   opening_value     = inventory_value - net_movement_value
 *   turnover          = cogs / average_inventory   (average = (opening + closing) / 2)
 *   days_of_cover     = period_days / turnover
 *
 * Classification (heuristic, documented): `dead` = on hand but no outbound
 * movement within `dead_days`; `slow` = turnover below 1 for the period;
 * `fast` otherwise. Quantities stay decimal(15,3); money is integer minor
 * units. Bounded GROUP BY queries (no N+1) on the `company` connection.
 */
class InventoryTurnoverReport
{
    /**
     * @return array{
     *     from: string,
     *     to: string,
     *     period_days: int,
     *     dead_days: int,
     *     rows: array<int, array<string, mixed>>,
     *     totals: array{cogs: int, inventory_value: int, dead: int, slow: int, fast: int, count: int}
     * }
     */
    public function build(
        ?int $branchId = null,
        ?string $from = null,
        ?string $to = null,
        ?string $class = null,
        int $deadDays = 90,
    ): array {
        $to ??= now()->toDateString();
        $from ??= CarbonImmutable::parse($to)->subYear()->addDay()->toDateString();

        $periodDays = max(1, (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) + 1);
        $deadDays = max(1, $deadDays);

        $stock = DB::connection('company')
            ->table('stock_masters as sm')
            ->join('items as i', 'i.id', '=', 'sm.item_id')
            ->when($branchId !== null, fn ($q) => $q->where('sm.branch_id', $branchId))
            ->groupBy('sm.item_id', 'i.code', 'i.name')
            ->selectRaw('sm.item_id as item_id')
            ->selectRaw('i.code as code')
            ->selectRaw('i.name as name')
            ->selectRaw('COALESCE(SUM(sm.current_quantity), 0) as quantity')
            ->selectRaw('COALESCE(SUM(sm.current_quantity * sm.average_cost), 0) as inventory_value')
            ->get()
            ->keyBy('item_id');

        $movement = DB::connection('company')
            ->table('stock_transactions')
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->where('status', 'confirmed')
            ->whereDate('transaction_date', '>=', $from)
            ->whereDate('transaction_date', '<=', $to)
            ->groupBy('item_id')
            ->selectRaw('item_id')
            ->selectRaw('COALESCE(SUM(quantity_out), 0) as out_qty')
            ->selectRaw('COALESCE(SUM(quantity_out * unit_cost), 0) as cogs')
            ->selectRaw('COALESCE(SUM(quantity_in * unit_cost), 0) as in_value')
            ->get()
            ->keyBy('item_id');

        $lastOut = DB::connection('company')
            ->table('stock_transactions')
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->where('status', 'confirmed')
            ->where('quantity_out', '>', 0)
            ->whereDate('transaction_date', '<=', $to)
            ->groupBy('item_id')
            ->selectRaw('item_id')
            ->selectRaw('MAX(transaction_date) as last_out_at')
            ->get()
            ->keyBy('item_id');

        $itemIds = $stock->keys()->merge($movement->keys())->unique()->values();

        $today = CarbonImmutable::parse($to);

        $rows = $itemIds->map(function ($itemId) use ($stock, $movement, $lastOut, $periodDays, $deadDays, $today): array {
            $itemId = (int) $itemId;
            $stockRow = $stock[$itemId] ?? null;
            $moveRow = $movement[$itemId] ?? null;

            $quantity = (float) ($stockRow->quantity ?? 0);
            $inventoryValue = (int) round((float) ($stockRow->inventory_value ?? 0));
            $cogs = (int) round((float) ($moveRow->cogs ?? 0));
            $inValue = (int) round((float) ($moveRow->in_value ?? 0));

            $netMovementValue = $inValue - $cogs;
            $openingValue = $inventoryValue - $netMovementValue;
            $averageInventory = max(0, ($openingValue + $inventoryValue) / 2);

            $turnover = $averageInventory > 0 ? round($cogs / $averageInventory, 2) : 0.0;
            $daysOfCover = $turnover > 0 ? (int) round($periodDays / $turnover) : null;

            $lastOutAt = $lastOut[$itemId]->last_out_at ?? null;
            $lastOutDate = $lastOutAt !== null ? substr((string) $lastOutAt, 0, 10) : null;
            $daysSinceLastOut = $lastOutDate !== null
                ? (int) CarbonImmutable::parse($lastOutDate)->diffInDays($today)
                : null;

            $class = $this->classify($quantity, $lastOutDate, $daysSinceLastOut, $turnover, $deadDays);

            return [
                'item_id' => $itemId,
                'code' => $stockRow->code ?? null,
                'name' => (string) ($stockRow->name ?? ''),
                'quantity' => $quantity,
                'inventory_value' => $inventoryValue,
                'cogs' => $cogs,
                'out_quantity' => (float) ($moveRow->out_qty ?? 0),
                'turnover' => $turnover,
                'days_of_cover' => $daysOfCover,
                'last_out_date' => $lastOutDate,
                'days_since_last_out' => $daysSinceLastOut,
                'class' => $class,
            ];
        });

        if ($class !== null) {
            $rows = $rows->filter(fn (array $row): bool => $row['class'] === $class);
        }

        $rows = $rows->sortByDesc('inventory_value')->values()->all();

        return [
            'from' => $from,
            'to' => $to,
            'period_days' => $periodDays,
            'dead_days' => $deadDays,
            'rows' => $rows,
            'totals' => [
                'cogs' => array_sum(array_column($rows, 'cogs')),
                'inventory_value' => array_sum(array_column($rows, 'inventory_value')),
                'dead' => count(array_filter($rows, fn (array $r): bool => $r['class'] === 'dead')),
                'slow' => count(array_filter($rows, fn (array $r): bool => $r['class'] === 'slow')),
                'fast' => count(array_filter($rows, fn (array $r): bool => $r['class'] === 'fast')),
                'count' => count($rows),
            ],
        ];
    }

    private function classify(float $quantity, ?string $lastOutDate, ?int $daysSinceLastOut, float $turnover, int $deadDays): string
    {
        if ($quantity > 0 && ($lastOutDate === null || ($daysSinceLastOut !== null && $daysSinceLastOut > $deadDays))) {
            return 'dead';
        }

        return $turnover < 1.0 ? 'slow' : 'fast';
    }
}
