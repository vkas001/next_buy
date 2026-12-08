<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CafeOrderLineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'item_id' => $this->item_id,
            'menu_item_id' => $this->menu_item_id,
            'description' => $this->description,
            'quantity' => (string) $this->quantity,
            'base_price_minor' => (int) $this->base_price_minor,
            'unit_price_minor' => (int) $this->unit_price_minor,
            'amount_minor' => (int) $this->amount_minor,
            'modifiers' => CafeOrderLineModifierResource::collection($this->whenLoaded('modifiers')),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
