<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SchoolTransportAssignmentResource extends JsonResource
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
            'route_id' => $this->route_id,
            'route_name' => $this->whenLoaded('route', fn () => $this->route?->name),
            'stop_id' => $this->stop_id,
            'stop_name' => $this->whenLoaded('stop', fn () => $this->stop?->name),
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
