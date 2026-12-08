<?php

declare(strict_types=1);

namespace Ibiz\Modules\Learning\Http\Resources;

use Ibiz\Modules\Learning\Models\LearnEnrollment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin LearnEnrollment */
class EnrollmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'course_id' => $this->course_id,
            'hrm_employee_id' => $this->hrm_employee_id,
            'status' => $this->status,
            'progress_percent' => (int) $this->progress_percent,
            'enrolled_on' => $this->enrolled_on?->toDateString(),
            'started_at' => $this->started_at?->toISOString(),
            'completed_at' => $this->completed_at?->toISOString(),
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
