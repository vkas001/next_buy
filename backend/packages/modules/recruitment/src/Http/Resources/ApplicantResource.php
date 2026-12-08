<?php

declare(strict_types=1);

namespace Ibiz\Modules\Recruitment\Http\Resources;

use Ibiz\Modules\Recruitment\Models\RecApplicant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin RecApplicant */
class ApplicantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'requisition_id' => $this->requisition_id,
            'posting_id' => $this->posting_id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'full_name' => $this->fullName(),
            'email' => $this->email,
            'phone' => $this->phone,
            'resume_url' => $this->resume_url,
            'source' => $this->source,
            'stage' => $this->stage,
            'stage_sort' => (int) $this->stage_sort,
            'hrm_employee_id' => $this->hrm_employee_id,
            'hired_at' => $this->hired_at?->toIso8601String(),
            'notes' => $this->notes,
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
