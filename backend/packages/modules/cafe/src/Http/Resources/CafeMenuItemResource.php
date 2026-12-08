<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CafeMenuItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'category_id' => $this->category_id,
            'station_id' => $this->station_id,
            'item_id' => $this->item_id,
            'name' => $this->name,
            'code' => $this->code,
            'description' => $this->description,
            'base_price_minor' => (int) $this->base_price_minor,
            'sort_order' => (int) $this->sort_order,
            'is_active' => (bool) $this->is_active,
            'category' => new CafeMenuCategoryResource($this->whenLoaded('category')),
            'station' => new CafeStationResource($this->whenLoaded('station')),
            'modifier_groups' => CafeModifierGroupResource::collection($this->whenLoaded('modifierGroups')),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
