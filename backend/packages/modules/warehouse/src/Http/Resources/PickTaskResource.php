<?php

declare(strict_types=1);

namespace Ibiz\Modules\Warehouse\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PickTaskResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'pick_wave_id' => $this->pick_wave_id,
            'item_id' => $this->item_id,
            'item_variant_id' => $this->item_variant_id,
            'item_unit_id' => $this->item_unit_id,
            'from_location_id' => $this->from_location_id,
            'stock_reservation_id' => $this->stock_reservation_id,
            'quantity' => (float) $this->quantity,
            'picked_quantity' => (float) $this->picked_quantity,
            'reference_type' => $this->reference_type,
            'reference_id' => $this->reference_id,
            'status' => $this->status,
            'picked_at' => $this->picked_at?->toISOString(),
        ];
    }
}
