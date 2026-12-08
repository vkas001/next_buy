<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Http\Resources;

use Ibiz\Modules\Hrm\Models\HrmEmploymentType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin HrmEmploymentType */
class EmploymentTypeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'is_paid' => (bool) $this->is_paid,
            'leave_eligible' => (bool) $this->leave_eligible,
            'payroll_eligible' => (bool) $this->payroll_eligible,
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
