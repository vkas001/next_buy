<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PriceTierResource extends JsonResource
{
    /**
     * Transform the price tier into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'description' => $this->description,
            'priority' => $this->priority,
            'is_active' => $this->is_active,
            'price_lists' => $this->whenLoaded('priceLists', fn () => $this->priceLists->map(fn ($list) => [
                'id' => $list->id,
                'name' => $list->name,
                'code' => $list->code,
            ])),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
