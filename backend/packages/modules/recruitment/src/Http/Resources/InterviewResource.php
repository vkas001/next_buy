<?php

declare(strict_types=1);

namespace Ibiz\Modules\Recruitment\Http\Resources;

use Ibiz\Modules\Recruitment\Models\RecInterview;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin RecInterview */
class InterviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'applicant_id' => $this->applicant_id,
            'round' => $this->round,
            'scheduled_at' => $this->scheduled_at?->toIso8601String(),
            'mode' => $this->mode,
            'interviewer_id' => $this->interviewer_id,
            'technical_score' => $this->technical_score,
            'communication_score' => $this->communication_score,
            'culture_score' => $this->culture_score,
            'recommendation' => $this->recommendation,
            'comments' => $this->comments,
            'status' => $this->status,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
