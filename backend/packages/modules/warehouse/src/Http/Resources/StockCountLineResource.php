<?php

declare(strict_types=1);

namespace Ibiz\Modules\Warehouse\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Count line. A blind count masks `expected_quantity`/`variance_quantity` until
 * approval — the controller/resource sets the non-persisted `reveal_expected`
 * attribute on the model before serializing.
 */
class StockCountLineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $reveal = (bool) ($this->reveal_expected ?? true);

        return [
            'id' => $this->id,
            'stock_count_id' => $this->stock_count_id,
            'item_id' => $this->item_id,
            'item_variant_id' => $this->item_variant_id,
            'item_unit_id' => $this->item_unit_id,
            'location_id' => $this->location_id,
            'expected_quantity' => $reveal ? (float) $this->expected_quantity : null,
            'counted_quantity' => $this->counted_quantity !== null ? (float) $this->counted_quantity : null,
            'variance_quantity' => $reveal && $this->variance_quantity !== null ? (float) $this->variance_quantity : null,
            'unit_cost' => (int) $this->unit_cost,
            'reason_id' => $this->reason_id,
            'stock_transaction_id' => $this->stock_transaction_id,
            'notes' => $this->notes,
            'counted_at' => $this->counted_at?->toISOString(),
        ];
    }
}
