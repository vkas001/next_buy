<?php

declare(strict_types=1);

namespace Ibiz\Modules\Warehouse\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PickWaveResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'wave_number' => $this->wave_number,
            'branch_id' => $this->branch_id,
            'location_id' => $this->location_id,
            'strategy' => $this->strategy,
            'status' => $this->status,
            'notes' => $this->notes,
            'released_at' => $this->released_at?->toISOString(),
            'picked_at' => $this->picked_at?->toISOString(),
            'tasks' => PickTaskResource::collection($this->whenLoaded('tasks')),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
