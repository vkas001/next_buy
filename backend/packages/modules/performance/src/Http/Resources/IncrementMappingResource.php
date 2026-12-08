<?php

declare(strict_types=1);

namespace Ibiz\Modules\Performance\Http\Resources;

use Ibiz\Modules\Performance\Models\PerfIncrementMapping;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PerfIncrementMapping */
class IncrementMappingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'min_score' => (float) $this->min_score,
            'max_score' => (float) $this->max_score,
            'increment_percent' => $this->increment_percent !== null ? (float) $this->increment_percent : null,
            'increment_amount_minor' => $this->increment_amount_minor !== null ? (int) $this->increment_amount_minor : null,
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
