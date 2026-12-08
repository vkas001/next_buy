<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Services;

use Ibiz\Modules\Inventory\Models\Stock\StockMaster;
use Ibiz\Modules\Inventory\Models\Stock\StockPeriodBalance;
use Ibiz\Modules\Inventory\Models\Stock\StockTransaction;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Illuminate\Support\Facades\DB;

/**
 * Per-fiscal-year stock balances (design §2.5 / §12).
 *
 * `snapshot()` derives a fiscal year's opening/closing balance per
 * (branch, item, unit, batch) from its stock_master movements; `carryForward()`
 * seeds the next year's opening balance from the closing balance. It never
 * mutates `stock_master` (R3) — the master aggregate is fiscal-year-agnostic,
 * so carry-forward is recorded as balance rows, not as duplicate postings.
 */
class StockPeriodBalanceService
{
    /**
     * Snapshot the closing balances for a fiscal year.
     *
     * @return int number of balance rows written
     */
    public function snapshot(FiscalYear $fiscalYear, ?int $branchId = null): int
    {
        return DB::connection('company')->transaction(function () use ($fiscalYear, $branchId): int {
            $rows = StockTransaction::query()
                ->where('fiscal_year_id', $fiscalYear->id)
                ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
                ->groupBy('branch_id', 'item_id', 'item_unit_id', 'stock_batch_id')
                ->selectRaw('branch_id, item_id, item_unit_id, stock_batch_id, SUM(quantity_in - quantity_out) as net_quantity')
                ->get();

            $previousId = $this->previousFiscalYearId($fiscalYear);
            $written = 0;

            foreach ($rows as $row) {
                $key = [
                    'branch_id' => $row->branch_id,
                    'item_id' => $row->item_id,
                    'unit_id' => $row->item_unit_id,
                    'batch_id' => $row->stock_batch_id,
                    'period' => 0,
                ];

                $opening = 0.0;

                if ($previousId !== null) {
                    $opening = (float) (StockPeriodBalance::query()
                        ->where('fiscal_year_id', $previousId)
                        ->where($key)
                        ->value('closing_quantity') ?? 0);
                }

                $closing = $opening + (float) $row->net_quantity;

                $averageCost = (int) (StockMaster::query()
                    ->where('branch_id', $row->branch_id)
                    ->where('item_id', $row->item_id)
                    ->where('item_unit_id', $row->item_unit_id)
                    ->value('average_cost') ?? 0);

                StockPeriodBalance::updateOrCreate(
                    ['fiscal_year_id' => $fiscalYear->id] + $key,
                    [
                        'opening_quantity' => $opening,
                        'closing_quantity' => $closing,
                        'average_cost' => $averageCost,
                        'closing_average_cost' => $averageCost,
                        'total_value' => (int) round($closing * $averageCost),
                    ]
                );

                $written++;
            }

            return $written;
        });
    }

    /**
     * Carry the closing balances of one fiscal year into the next as opening
     * balances (via `snapshot()` + balance rows; no stock_master mutation).
     *
     * @return int number of balance rows written for the target year
     */
    public function carryForward(FiscalYear $from, FiscalYear $to): int
    {
        $this->snapshot($from);

        return DB::connection('company')->transaction(function () use ($from, $to): int {
            $rows = StockPeriodBalance::query()
                ->where('fiscal_year_id', $from->id)
                ->where('period', 0)
                ->get();

            $written = 0;

            foreach ($rows as $row) {
                $closing = (float) $row->closing_quantity;

                StockPeriodBalance::updateOrCreate(
                    [
                        'fiscal_year_id' => $to->id,
                        'branch_id' => $row->branch_id,
                        'item_id' => $row->item_id,
                        'unit_id' => $row->unit_id,
                        'batch_id' => $row->batch_id,
                        'period' => 0,
                    ],
                    [
                        'opening_quantity' => $closing,
                        'closing_quantity' => $closing,
                        'average_cost' => (int) $row->closing_average_cost,
                        'closing_average_cost' => (int) $row->closing_average_cost,
                        'total_value' => (int) $row->total_value,
                    ]
                );

                $written++;
            }

            return $written;
        });
    }

    private function previousFiscalYearId(FiscalYear $fiscalYear): ?int
    {
        $id = FiscalYear::query()
            ->where('start_date', '<', $fiscalYear->start_date)
            ->orderByDesc('start_date')
            ->value('id');

        return $id !== null ? (int) $id : null;
    }
}
