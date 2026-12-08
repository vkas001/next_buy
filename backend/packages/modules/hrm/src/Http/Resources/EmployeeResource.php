<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Http\Resources;

use Ibiz\Modules\Hrm\Models\HrmEmployee;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin HrmEmployee */
class EmployeeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee_code' => $this->employee_code,
            'user_id' => $this->user_id,
            'has_login' => $this->hasLogin(),
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'full_name' => $this->fullName(),
            'gender' => $this->gender,
            'date_of_birth' => $this->date_of_birth?->toDateString(),
            'date_of_birth_bs' => $this->date_of_birth_bs,
            'marital_status' => $this->marital_status,
            'blood_group' => $this->blood_group,
            'work_email' => $this->work_email,
            'personal_email' => $this->personal_email,
            'phone' => $this->phone,
            'alternate_phone' => $this->alternate_phone,
            'address_permanent' => $this->address_permanent,
            'address_temporary' => $this->address_temporary,
            'city' => $this->city,
            'state' => $this->state,
            'country' => $this->country,
            'postal_code' => $this->postal_code,
            'department_id' => $this->department_id,
            'designation_id' => $this->designation_id,
            'grade_id' => $this->grade_id,
            'employment_type_id' => $this->employment_type_id,
            'primary_branch_id' => $this->primary_branch_id,
            'reporting_manager_id' => $this->reporting_manager_id,
            'cost_centre_id' => $this->cost_centre_id,
            'joined_on' => $this->joined_on?->toDateString(),
            'joined_on_bs' => $this->joined_on_bs,
            'confirmed_on' => $this->confirmed_on?->toDateString(),
            'exited_on' => $this->exited_on?->toDateString(),
            'exited_on_bs' => $this->exited_on_bs,
            'status' => $this->status?->value,
            'pan_number' => $this->pan_number,
            'ssf_number' => $this->ssf_number,
            'citizenship_number' => $this->citizenship_number,
            'national_id' => $this->national_id,
            'notes' => $this->notes,
            'department' => new DepartmentResource($this->whenLoaded('department')),
            'designation' => new DesignationResource($this->whenLoaded('designation')),
            'grade' => new GradeResource($this->whenLoaded('grade')),
            'employment_type' => new EmploymentTypeResource($this->whenLoaded('employmentType')),
            'cost_centre' => new CostCentreResource($this->whenLoaded('costCentre')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
