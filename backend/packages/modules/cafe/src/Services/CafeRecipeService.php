<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Services;

use Ibiz\Modules\Cafe\Models\CafeOrder;
use Ibiz\Modules\Cafe\Models\CafeOrderLine;
use Ibiz\Modules\Cafe\Models\CafeRecipe;
use Ibiz\Modules\Inventory\Services\StockMovementService;
use Illuminate\Support\Facades\Auth;

/**
 * Ingredient depletion: when a cafe sale posts, each recipe-backed line depletes
 * its ingredients through the shared {@see StockMovementService} (a
 * `production_out` movement per ingredient, idempotent per order/line/recipe
 * line). No parallel stock ledger is written here.
 */
class CafeRecipeService
{
    public function __construct(private readonly StockMovementService $stockMovement) {}

    /**
     * Deplete the ingredients for every recipe-backed line of a posted order.
     *
     * @return int the number of stock movements posted
     */
    public function depleteForOrder(CafeOrder $order, ?int $branchId, ?int $fiscalYearId): int
    {
        $posted = 0;

        foreach ($order->lines()->get() as $line) {
            if (! $line instanceof CafeOrderLine || $line->menu_item_id === null) {
                continue;
            }

            $recipe = CafeRecipe::query()
                ->where('menu_item_id', (int) $line->menu_item_id)
                ->where('is_active', true)
                ->with('lines')
                ->first();

            if ($recipe === null || $recipe->lines->isEmpty()) {
                continue;
            }

            foreach ($recipe->lines as $recipeLine) {
                $quantity = (float) $recipeLine->quantity * (float) $line->quantity;

                if ($quantity <= 0) {
                    continue;
                }

                $this->stockMovement->postMovement([
                    'item_id' => (int) $recipeLine->ingredient_item_id,
                    'item_unit_id' => $recipeLine->unit_id !== null ? (int) $recipeLine->unit_id : null,
                    'branch_id' => $branchId,
                    'fiscal_year_id' => $fiscalYearId,
                    'type_code' => 'production_out',
                    'quantity' => number_format($quantity, 3, '.', ''),
                    'unit_cost' => 0,
                    'reference_type' => 'cafe_order',
                    'reference_id' => (int) $order->id,
                    'reference_number' => $order->order_no,
                    'narration' => 'Recipe depletion for cafe order '.$order->order_no,
                    'idempotency_key' => 'cafe_recipe:'.$order->id.':'.$line->id.':'.$recipeLine->id,
                    'created_by' => Auth::id(),
                ]);

                $posted++;
            }
        }

        return $posted;
    }
}
