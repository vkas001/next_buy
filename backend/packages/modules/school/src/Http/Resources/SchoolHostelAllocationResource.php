<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SchoolHostelAllocationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'student_id' => $this->student_id,
            'student_admission_no' => $this->whenLoaded('student', fn () => $this->student?->admission_no),
            'room_id' => $this->room_id,
            'room_no' => $this->whenLoaded('room', fn () => $this->room?->room_no),
            'hostel_id' => $this->whenLoaded('room', fn () => $this->room?->hostel_id),
            'allocated_on' => $this->allocated_on?->toDateString(),
            'vacated_on' => $this->vacated_on?->toDateString(),
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
