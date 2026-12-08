<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StockReservationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'branch_id' => $this->branch_id,
            'item_id' => $this->item_id,
            'item_variant_id' => $this->item_variant_id,
            'item_unit_id' => $this->item_unit_id,
            'quantity' => $this->quantity,
            'reference_type' => $this->reference_type,
            'reference_id' => $this->reference_id,
            'status' => $this->status,
            'released_at' => $this->released_at?->toISOString(),
            'consumed_at' => $this->consumed_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'item' => $this->whenLoaded('item', fn (): array => [
                'id' => $this->item->id,
                'name' => $this->item->name,
                'code' => $this->item->code,
            ]),
        ];
    }
}
