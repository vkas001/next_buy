<?php

declare(strict_types=1);

namespace Ibiz\Modules\Appointments\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ApptResourceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'department_id' => $this->department_id,
            'resource_type' => $this->resource_type,
            'code' => $this->code,
            'name' => $this->name,
            'capacity' => (int) $this->capacity,
            'color' => $this->color,
            'attributes' => $this->attributes ?? [],
            'is_active' => (bool) $this->is_active,
            'department' => $this->whenLoaded('department', fn () => $this->department ? [
                'id' => $this->department->id,
                'name' => $this->department->name,
                'code' => $this->department->code,
            ] : null),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
