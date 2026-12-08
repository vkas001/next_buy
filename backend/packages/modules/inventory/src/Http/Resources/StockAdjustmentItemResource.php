<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StockAdjustmentItemResource extends JsonResource
{
    /**
     * Transform the stock adjustment item into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'stock_adjustment_id' => $this->stock_adjustment_id,
            'stock_transaction_id' => $this->stock_transaction_id,
            'item_id' => $this->item_id,
            'item_variant_id' => $this->item_variant_id,
            'item_unit_id' => $this->item_unit_id,
            'stock_batch_id' => $this->stock_batch_id,
            'quantity' => $this->quantity,
            'unit_cost' => $this->unit_cost,
            'reason' => $this->reason,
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
        ];
    }
}
