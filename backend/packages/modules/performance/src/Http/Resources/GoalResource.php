<?php

declare(strict_types=1);

namespace Ibiz\Modules\Performance\Http\Resources;

use Ibiz\Modules\Performance\Models\PerfGoal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PerfGoal */
class GoalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee_id' => $this->employee_id,
            'title' => $this->title,
            'description' => $this->description,
            'type' => $this->type,
            'period' => $this->period,
            'target_value' => (float) $this->target_value,
            'actual_value' => (float) $this->actual_value,
            'unit' => $this->unit,
            'weight' => $this->weight !== null ? (float) $this->weight : null,
            'progress_percent' => $this->progressPercent(),
            'status' => $this->status,
            'due_on' => $this->due_on?->toDateString(),
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
