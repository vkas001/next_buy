<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StockBatchResource extends JsonResource
{
    /**
     * Transform the stock batch into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'item_id' => $this->item_id,
            'item_variant_id' => $this->item_variant_id,
            'batch_number' => $this->batch_number,
            'supplier_batch_number' => $this->supplier_batch_number,
            'manufacturing_date' => $this->manufacturing_date,
            'expiry_date' => $this->expiry_date,
            'received_date' => $this->received_date,
            'initial_quantity' => $this->initial_quantity,
            'current_quantity' => $this->current_quantity,
            'unit_cost' => $this->unit_cost,
            'status' => $this->status,
            'reference_type' => $this->reference_type,
            'reference_id' => $this->reference_id,
            'item' => $this->whenLoaded('item', fn () => [
                'id' => $this->item?->id,
                'name' => $this->item?->name,
                'code' => $this->item?->code,
            ]),
            'item_variant' => $this->whenLoaded('itemVariant', fn () => [
                'id' => $this->itemVariant?->id,
                'variant_name' => $this->itemVariant?->variant_name,
            ]),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
