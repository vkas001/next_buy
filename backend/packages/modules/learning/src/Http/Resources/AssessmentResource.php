<?php

declare(strict_types=1);

namespace Ibiz\Modules\Learning\Http\Resources;

use Ibiz\Modules\Learning\Models\LearnAssessment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin LearnAssessment */
class AssessmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'course_id' => $this->course_id,
            'enrollment_id' => $this->enrollment_id,
            'hrm_employee_id' => $this->hrm_employee_id,
            'title' => $this->title,
            'max_score' => (int) $this->max_score,
            'passing_score' => (int) $this->passing_score,
            'score' => $this->score,
            'attempt_no' => (int) $this->attempt_no,
            'status' => $this->status,
            'taken_at' => $this->taken_at?->toISOString(),
            'certification_id' => $this->certification_id,
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
