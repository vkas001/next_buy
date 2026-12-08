<?php

declare(strict_types=1);

namespace Ibiz\Modules\Performance\Http\Resources;

use Ibiz\Modules\Performance\Models\PerfReviewCycleParticipant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PerfReviewCycleParticipant */
class ReviewCycleParticipantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'cycle_id' => $this->cycle_id,
            'employee_id' => $this->employee_id,
            'reviewer_employee_id' => $this->reviewer_employee_id,
            'review_type' => $this->review_type,
            'status' => $this->status,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
