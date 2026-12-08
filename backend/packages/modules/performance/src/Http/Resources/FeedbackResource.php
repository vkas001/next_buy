<?php

declare(strict_types=1);

namespace Ibiz\Modules\Performance\Http\Resources;

use Ibiz\Modules\Performance\Models\PerfFeedback;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PerfFeedback */
class FeedbackResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee_id' => $this->employee_id,
            'author_employee_id' => $this->author_employee_id,
            'type' => $this->type,
            'content' => $this->content,
            'rating' => $this->rating !== null ? (int) $this->rating : null,
            'is_pip' => (bool) $this->is_pip,
            'pip_status' => $this->pip_status,
            'pip_due_on' => $this->pip_due_on?->toDateString(),
            'occurred_on' => $this->occurred_on?->toDateString(),
            'is_private' => (bool) $this->is_private,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
