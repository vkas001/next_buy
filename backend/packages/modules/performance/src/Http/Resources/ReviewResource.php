<?php

declare(strict_types=1);

namespace Ibiz\Modules\Performance\Http\Resources;

use Ibiz\Modules\Performance\Models\PerfReview;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PerfReview */
class ReviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'cycle_id' => $this->cycle_id,
            'participant_id' => $this->participant_id,
            'employee_id' => $this->employee_id,
            'reviewer_employee_id' => $this->reviewer_employee_id,
            'review_type' => $this->review_type,
            'score' => $this->score !== null ? (float) $this->score : null,
            'comments' => $this->comments,
            'strengths' => $this->strengths,
            'improvements' => $this->improvements,
            'increment_percent' => $this->increment_percent !== null ? (float) $this->increment_percent : null,
            'increment_amount_minor' => $this->increment_amount_minor !== null ? (int) $this->increment_amount_minor : null,
            'status' => $this->status,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
