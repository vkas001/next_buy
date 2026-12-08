<?php

declare(strict_types=1);

namespace Ibiz\Modules\Reports\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stockout / demand forecasting — a simple trailing-average velocity
 * projection over posted sales (`sales_document_items` joined to
 * `sales_documents`) against on-hand stock (`stock_masters`).
 *
 * Per item, over a trailing `lookback_days` window ending at `as_of`:
 *   avg_daily_velocity   = SUM(sold quantity) / lookback_days
 *   days_to_stockout     = floor(on_hand / avg_daily_velocity)   (null when no velocity)
 *   projected_stockout   = as_of + days_to_stockout
 *   projected_30d_demand = ceil(avg_daily_velocity * 30)
 *   suggested_reorder    = ceil(avg_daily_velocity * lead_time_days) - on_hand  (min 0)
 *
 * HEURISTIC (clearly labelled in the `note`): a flat trailing average. It does
 * not model seasonality, promotions, lead-time variability or known future
 * demand — treat it as a directional signal, not a plan. Read-only; quantities
 * stay decimal(15,3). Bounded GROUP BY queries (no N+1) on the `company`
 * connection.
 */
class DemandForecastReport
{
    /**
     * @return array{
     *     as_of: string,
     *     lookback_days: int,
     *     lead_time_days: int,
     *     rows: array<int, array<string, mixed>>,
     *     totals: array{items: int, at_risk: int},
     *     note: string
     * }
     */
    public function build(
        ?int $branchId = null,
        int $lookbackDays = 90,
        int $leadTimeDays = 7,
        ?string $asOf = null,
    ): array {
        $asOf = $asOf ?: now()->toDateString();
        $lookbackDays = max(1, $lookbackDays);
        $leadTimeDays = max(0, $leadTimeDays);
        $from = CarbonImmutable::parse($asOf)->subDays($lookbackDays - 1)->toDateString();

        $stock = DB::connection('company')
            ->table('stock_masters as sm')
            ->when($branchId !== null, fn ($q) => $q->where('sm.branch_id', $branchId))
            ->groupBy('sm.item_id')
            ->selectRaw('sm.item_id as item_id')
            ->selectRaw('COALESCE(SUM(sm.current_quantity), 0) as on_hand')
            ->selectRaw('COALESCE(SUM(sm.reorder_level), 0) as reorder_level')
            ->get()
            ->keyBy('item_id');

        $velocity = $this->salesVelocity($branchId, $from, $asOf);

        $itemIds = $stock->keys()->merge($velocity->keys())->unique()->values();
        $names = $this->itemNames($itemIds);

        $rows = $itemIds->map(function ($itemId) use ($stock, $velocity, $names, $lookbackDays, $leadTimeDays, $asOf): array {
            $itemId = (int) $itemId;
            $stockRow = $stock[$itemId] ?? null;
            $soldQuantity = (float) ($velocity[$itemId]->sold_quantity ?? 0);

            $onHand = (float) ($stockRow->on_hand ?? 0);
            $reorderLevel = (float) ($stockRow->reorder_level ?? 0);

            $dailyVelocity = $soldQuantity / $lookbackDays;
            $daysToStockout = $dailyVelocity > 0
                ? max(0, (int) floor($onHand / $dailyVelocity))
                : null;
            $projectedStockout = $daysToStockout !== null
                ? CarbonImmutable::parse($asOf)->addDays($daysToStockout)->toDateString()
                : null;

            $suggestedReorder = max(0, (int) ceil($dailyVelocity * $leadTimeDays) - (int) floor($onHand));

            $risk = match (true) {
                $daysToStockout !== null && $daysToStockout <= $leadTimeDays => 'stockout',
                $daysToStockout !== null && $daysToStockout <= $leadTimeDays * 3 => 'warning',
                default => 'ok',
            };

            $name = $names[$itemId] ?? null;

            return [
                'item_id' => $itemId,
                'code' => $name->code ?? null,
                'name' => (string) ($name->name ?? ''),
                'on_hand' => $onHand,
                'reorder_level' => $reorderLevel,
                'sold_quantity' => $soldQuantity,
                'avg_daily_velocity' => round($dailyVelocity, 4),
                'days_to_stockout' => $daysToStockout,
                'projected_stockout_date' => $projectedStockout,
                'projected_30d_demand' => (int) ceil($dailyVelocity * 30),
                'suggested_reorder_quantity' => $suggestedReorder,
                'risk' => $risk,
            ];
        });

        $rows = $rows
            ->sortBy(fn (array $row): int => $row['days_to_stockout'] ?? PHP_INT_MAX)
            ->values()
            ->all();

        return [
            'as_of' => $asOf,
            'lookback_days' => $lookbackDays,
            'lead_time_days' => $leadTimeDays,
            'rows' => $rows,
            'totals' => [
                'items' => count($rows),
                'at_risk' => count(array_filter($rows, fn (array $r): bool => $r['risk'] === 'stockout')),
            ],
            'note' => 'Projection is a flat trailing-average velocity heuristic; it does not model seasonality, promotions or lead-time variability.',
        ];
    }

    /**
     * Net sold quantity per item over posted sales documents in the window.
     *
     * @return Collection<int, object>
     */
    private function salesVelocity(?int $branchId, string $from, string $asOf): Collection
    {
        if (! Schema::connection('company')->hasTable('sales_document_items')
            || ! Schema::connection('company')->hasTable('sales_documents')) {
            return collect();
        }

        return DB::connection('company')
            ->table('sales_document_items as sdi')
            ->join('sales_documents as sd', 'sd.id', '=', 'sdi.sales_document_id')
            ->when($branchId !== null, fn ($q) => $q->where('sd.branch_id', $branchId))
            ->where('sd.document_status', 'posted')
            ->whereDate('sd.document_date', '>=', $from)
            ->whereDate('sd.document_date', '<=', $asOf)
            ->groupBy('sdi.item_id')
            ->selectRaw('sdi.item_id as item_id')
            ->selectRaw('COALESCE(SUM(sdi.quantity), 0) as sold_quantity')
            ->get()
            ->keyBy('item_id');
    }

    /**
     * @param  Collection<int, mixed>  $itemIds
     * @return Collection<int, object>
     */
    private function itemNames(Collection $itemIds): Collection
    {
        if ($itemIds->isEmpty()) {
            return collect();
        }

        return DB::connection('company')
            ->table('items')
            ->whereIn('id', $itemIds->all())
            ->get(['id', 'code', 'name'])
            ->keyBy('id');
    }
}
