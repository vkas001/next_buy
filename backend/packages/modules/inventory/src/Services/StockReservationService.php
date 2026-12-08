<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Services;

use Ibiz\Modules\Inventory\Exceptions\InsufficientStockException;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Stock\StockMaster;
use Ibiz\Modules\Inventory\Models\Stock\StockReservation;
use Illuminate\Support\Facades\DB;

/**
 * Reservation lifecycle (design §8). Reservations are branch-scoped and
 * stored in the item's MAIN unit; `stock_masters.reserved_quantity` mirrors the
 * sum of active reservations. Consumption happens atomically inside
 * StockMovementService when the outbound movement posts.
 */
class StockReservationService
{
    /**
     * Reserve stock for a source document (e.g. a sales order/quotation).
     *
     * @param  array<int, array<string, mixed>>  $lines  each: item_id, item_variant_id?, item_unit_id?, quantity (entered unit)
     */
    public function reserve(array $lines, string $referenceType, int $referenceId, ?int $branchId, ?int $userId = null): void
    {
        DB::connection('company')->transaction(function () use ($lines, $referenceType, $referenceId, $branchId, $userId): void {
            foreach ($lines as $line) {
                $itemId = (int) $line['item_id'];
                $variantId = isset($line['item_variant_id']) ? (int) $line['item_variant_id'] : null;
                $unitId = isset($line['item_unit_id']) ? (int) $line['item_unit_id'] : null;
                $entered = (float) $line['quantity'];

                if ($entered <= 0) {
                    continue;
                }

                $quantity = $entered * $this->factor($unitId);
                $mainUnitId = $this->mainUnitId($itemId) ?? $unitId;

                $master = StockMaster::query()
                    ->where('branch_id', $branchId)
                    ->where('item_id', $itemId)
                    ->where('item_variant_id', $variantId)
                    ->where('item_unit_id', $mainUnitId)
                    ->lockForUpdate()
                    ->first();

                $available = $master !== null ? (float) $master->available_quantity : 0.0;

                if ($master === null || $available + StockMovementService::QUANTITY_TOLERANCE < $quantity) {
                    throw InsufficientStockException::forItem($itemId, $branchId, $available, $quantity);
                }

                $reserved = (float) $master->reserved_quantity + $quantity;
                $master->reserved_quantity = $reserved;
                $master->available_quantity = max(0, (float) $master->current_quantity - $reserved);
                $master->save();

                StockReservation::create([
                    'branch_id' => $branchId,
                    'item_id' => $itemId,
                    'item_variant_id' => $variantId,
                    'item_unit_id' => $mainUnitId,
                    'quantity' => $quantity,
                    'reference_type' => $referenceType,
                    'reference_id' => $referenceId,
                    'status' => 'active',
                    'created_by' => $userId,
                ]);
            }
        });
    }

    /**
     * Release every active reservation for a source document (cancel/expiry).
     */
    public function release(string $referenceType, int $referenceId): void
    {
        DB::connection('company')->transaction(function () use ($referenceType, $referenceId): void {
            $reservations = StockReservation::query()
                ->where('status', 'active')
                ->where('reference_type', $referenceType)
                ->where('reference_id', $referenceId)
                ->lockForUpdate()
                ->get();

            foreach ($reservations as $reservation) {
                $master = StockMaster::query()
                    ->where('branch_id', $reservation->branch_id)
                    ->where('item_id', $reservation->item_id)
                    ->where('item_variant_id', $reservation->item_variant_id)
                    ->where('item_unit_id', $reservation->item_unit_id)
                    ->lockForUpdate()
                    ->first();

                if ($master !== null) {
                    $reserved = max(0, (float) $master->reserved_quantity - (float) $reservation->quantity);
                    $master->reserved_quantity = $reserved;
                    $master->available_quantity = max(0, (float) $master->current_quantity - $reserved);
                    $master->save();
                }

                $reservation->status = 'released';
                $reservation->released_at = now();
                $reservation->save();
            }
        });
    }

    private function factor(?int $unitId): float
    {
        if ($unitId === null) {
            return 1.0;
        }

        $factor = ItemUnit::query()->whereKey($unitId)->value('conversion_factor');

        return $factor !== null && (float) $factor > 0 ? (float) $factor : 1.0;
    }

    private function mainUnitId(int $itemId): ?int
    {
        $id = ItemUnit::query()->where('item_id', $itemId)->where('is_main', true)->value('id');

        return $id !== null ? (int) $id : null;
    }
}
