<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PriceListResource extends JsonResource
{
    /**
     * Transform the price list into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'price_tier_id' => $this->price_tier_id,
            'name' => $this->name,
            'code' => $this->code,
            'valid_from' => $this->valid_from?->toDateString(),
            'valid_to' => $this->valid_to?->toDateString(),
            'is_default' => $this->is_default,
            'is_active' => $this->is_active,
            'notes' => $this->notes,
            'price_tier' => $this->whenLoaded('priceTier', fn () => [
                'id' => $this->priceTier->id,
                'name' => $this->priceTier->name,
                'code' => $this->priceTier->code,
                'priority' => $this->priceTier->priority,
            ]),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
