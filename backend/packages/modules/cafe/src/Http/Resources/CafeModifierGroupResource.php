<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CafeModifierGroupResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'selection_type' => $this->selection_type,
            'is_required' => (bool) $this->is_required,
            'min_select' => (int) $this->min_select,
            'max_select' => (int) $this->max_select,
            'sort_order' => (int) $this->sort_order,
            'is_active' => (bool) $this->is_active,
            'modifiers' => CafeModifierResource::collection($this->whenLoaded('modifiers')),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
