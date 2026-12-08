<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Http\Resources;

use Ibiz\Modules\Hrm\Models\HrmDesignation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin HrmDesignation */
class DesignationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'code' => $this->code,
            'grade_id' => $this->grade_id,
            'department_id' => $this->department_id,
            'is_active' => (bool) $this->is_active,
            'grade' => new GradeResource($this->whenLoaded('grade')),
            'department' => new DepartmentResource($this->whenLoaded('department')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
