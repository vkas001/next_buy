<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SchoolHostelRoomResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $capacity = (int) $this->capacity;
        $occupied = (int) $this->occupied;

        return [
            'id' => $this->id,
            'hostel_id' => $this->hostel_id,
            'hostel_name' => $this->whenLoaded('hostel', fn () => $this->hostel?->name),
            'room_no' => $this->room_no,
            'capacity' => $capacity,
            'occupied' => $occupied,
            'available' => max(0, $capacity - $occupied),
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
