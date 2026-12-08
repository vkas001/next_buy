<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StockMasterResource extends JsonResource
{
    /**
     * Transform the stock master into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'item_id' => $this->item_id,
            'item_variant_id' => $this->item_variant_id,
            'branch_id' => $this->branch_id,
            'item_unit_id' => $this->item_unit_id,
            'opening_quantity' => $this->opening_quantity,
            'opening_value' => $this->opening_value,
            'current_quantity' => $this->current_quantity,
            'reserved_quantity' => $this->reserved_quantity,
            'available_quantity' => $this->available_quantity,
            'unit_quantity' => $this->unit_quantity,
            'average_cost' => $this->average_cost,
            'last_purchase_cost' => $this->last_purchase_cost,
            'minimum_stock_level' => $this->minimum_stock_level,
            'maximum_stock_level' => $this->maximum_stock_level,
            'reorder_level' => $this->reorder_level,
            'stock_status' => $this->stock_status,
            'item' => $this->whenLoaded('item', fn () => [
                'id' => $this->item?->id,
                'name' => $this->item?->name,
                'code' => $this->item?->code,
            ]),
            'item_unit' => $this->whenLoaded('itemUnit', fn () => [
                'id' => $this->itemUnit?->id,
                'name' => $this->itemUnit?->name,
            ]),
            'item_variant' => $this->whenLoaded('itemVariant', fn () => [
                'id' => $this->itemVariant?->id,
                'name' => $this->itemVariant?->variant_name,
            ]),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
