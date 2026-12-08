<?php

declare(strict_types=1);

namespace Ibiz\Modules\Learning\Http\Resources;

use Ibiz\Modules\Learning\Models\LearnSkillMatrix;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin LearnSkillMatrix */
class SkillMatrixResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'hrm_employee_id' => $this->hrm_employee_id,
            'skill' => $this->skill,
            'level' => (int) $this->level,
            'assessed_on' => $this->assessed_on?->toDateString(),
            'notes' => $this->notes,
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
