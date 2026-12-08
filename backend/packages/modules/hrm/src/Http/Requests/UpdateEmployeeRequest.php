<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Http\Requests;

use Ibiz\Modules\Hrm\Enums\EmploymentStatus;
use Ibiz\Modules\Hrm\Http\Requests\Concerns\ValidatesHrmInput;
use Ibiz\Modules\Hrm\Models\HrmCostCentre;
use Ibiz\Modules\Hrm\Models\HrmDepartment;
use Ibiz\Modules\Hrm\Models\HrmDesignation;
use Ibiz\Modules\Hrm\Models\HrmEmployee;
use Ibiz\Modules\Hrm\Models\HrmEmploymentType;
use Ibiz\Modules\Hrm\Models\HrmGrade;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEmployeeRequest extends FormRequest
{
    use ValidatesHrmInput;

    /**
     * Authorization is route-level (`permission:hrm:employee:edit`).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $id = (int) $this->route('id');

        return [
            'employee_code' => ['sometimes', 'required', 'string', 'max:60', Rule::unique(HrmEmployee::class, 'employee_code')->ignore($id)->whereNull('deleted_at')],
            'first_name' => ['sometimes', 'required', 'string', 'max:120'],
            'last_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'gender' => ['sometimes', 'nullable', 'string', 'max:32'],
            'date_of_birth' => ['sometimes', 'nullable', 'date'],
            'date_of_birth_bs' => ['sometimes', 'nullable', 'string', 'max:16'],
            'marital_status' => ['sometimes', 'nullable', 'string', 'max:32'],
            'blood_group' => ['sometimes', 'nullable', 'string', 'max:16'],
            'work_email' => ['sometimes', 'nullable', 'email', 'max:160'],
            'personal_email' => ['sometimes', 'nullable', 'email', 'max:160'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32'],
            'alternate_phone' => ['sometimes', 'nullable', 'string', 'max:32'],
            'address_permanent' => ['sometimes', 'nullable', 'string', 'max:255'],
            'address_temporary' => ['sometimes', 'nullable', 'string', 'max:255'],
            'city' => ['sometimes', 'nullable', 'string', 'max:120'],
            'state' => ['sometimes', 'nullable', 'string', 'max:120'],
            'country' => ['sometimes', 'nullable', 'string', 'max:120'],
            'postal_code' => ['sometimes', 'nullable', 'string', 'max:16'],
            ...$this->relationRules($id),
            'joined_on' => ['sometimes', 'nullable', 'date'],
            'joined_on_bs' => ['sometimes', 'nullable', 'string', 'max:16'],
            'confirmed_on' => ['sometimes', 'nullable', 'date'],
            'exited_on' => ['sometimes', 'nullable', 'date'],
            'exited_on_bs' => ['sometimes', 'nullable', 'string', 'max:16'],
            'status' => ['sometimes', Rule::in(EmploymentStatus::values())],
            'pan_number' => ['sometimes', 'nullable', 'string', 'max:32'],
            'ssf_number' => ['sometimes', 'nullable', 'string', 'max:32'],
            'citizenship_number' => ['sometimes', 'nullable', 'string', 'max:64'],
            'national_id' => ['sometimes', 'nullable', 'string', 'max:64'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function relationRules(int $id): array
    {
        return [
            'department_id' => ['sometimes', 'nullable', 'integer', Rule::exists(HrmDepartment::class, 'id')->whereNull('deleted_at')],
            'designation_id' => ['sometimes', 'nullable', 'integer', Rule::exists(HrmDesignation::class, 'id')->whereNull('deleted_at')],
            'grade_id' => ['sometimes', 'nullable', 'integer', Rule::exists(HrmGrade::class, 'id')->whereNull('deleted_at')],
            'employment_type_id' => ['sometimes', 'nullable', 'integer', Rule::exists(HrmEmploymentType::class, 'id')->whereNull('deleted_at')],
            'primary_branch_id' => ['sometimes', 'nullable', 'integer', $this->companyExists('branches')],
            'reporting_manager_id' => ['sometimes', 'nullable', 'integer', Rule::exists(HrmEmployee::class, 'id')->whereNot('id', $id)->whereNull('deleted_at')],
            'cost_centre_id' => ['sometimes', 'nullable', 'integer', Rule::exists(HrmCostCentre::class, 'id')->whereNull('deleted_at')],
        ];
    }
}
