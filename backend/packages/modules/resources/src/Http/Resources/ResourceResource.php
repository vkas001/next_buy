<?php

declare(strict_types=1);

namespace Ibiz\Modules\Resources\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ResourceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'resource_type_id' => $this->resource_type_id,
            'type_code' => $this->whenLoaded('type', fn () => $this->type->code),
            'parent_id' => $this->parent_id,
            'code' => $this->code,
            'name' => $this->name,
            'capacity' => (int) $this->capacity,
            'status' => $this->status,
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
