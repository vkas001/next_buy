<?php

declare(strict_types=1);

namespace Ibiz\Modules\Recruitment\Http\Resources;

use Ibiz\Modules\Recruitment\Models\RecJobRequisition;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin RecJobRequisition */
class RequisitionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'requisition_no' => $this->requisition_no,
            'title' => $this->title,
            'department_id' => $this->department_id,
            'designation_id' => $this->designation_id,
            'employment_type_id' => $this->employment_type_id,
            'position_count' => (int) $this->position_count,
            'location' => $this->location,
            'description' => $this->description,
            'status' => $this->status,
            'requested_by' => $this->requested_by,
            'approved_by' => $this->approved_by,
            'approved_at' => $this->approved_at?->toIso8601String(),
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
