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

class StoreEmployeeRequest extends FormRequest
{
    use ValidatesHrmInput;

    /**
     * Authorization is route-level (`permission:hrm:employee:create`).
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
        return [
            'employee_code' => ['required', 'string', 'max:60', Rule::unique(HrmEmployee::class, 'employee_code')->whereNull('deleted_at')],
            'first_name' => ['required', 'string', 'max:120'],
            'last_name' => ['nullable', 'string', 'max:120'],
            'gender' => ['nullable', 'string', 'max:32'],
            'date_of_birth' => ['nullable', 'date'],
            'date_of_birth_bs' => ['nullable', 'string', 'max:16'],
            'marital_status' => ['nullable', 'string', 'max:32'],
            'blood_group' => ['nullable', 'string', 'max:16'],
            'work_email' => ['nullable', 'email', 'max:160'],
            'personal_email' => ['nullable', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:32'],
            'alternate_phone' => ['nullable', 'string', 'max:32'],
            'address_permanent' => ['nullable', 'string', 'max:255'],
            'address_temporary' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'max:120'],
            'country' => ['nullable', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:16'],
            ...$this->relationRules(),
            'joined_on' => ['nullable', 'date'],
            'joined_on_bs' => ['nullable', 'string', 'max:16'],
            'confirmed_on' => ['nullable', 'date', 'after_or_equal:joined_on'],
            'exited_on' => ['nullable', 'date', 'after_or_equal:joined_on'],
            'exited_on_bs' => ['nullable', 'string', 'max:16'],
            'status' => ['nullable', Rule::in(EmploymentStatus::values())],
            'pan_number' => ['nullable', 'string', 'max:32'],
            'ssf_number' => ['nullable', 'string', 'max:32'],
            'citizenship_number' => ['nullable', 'string', 'max:64'],
            'national_id' => ['nullable', 'string', 'max:64'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function relationRules(): array
    {
        return [
            'department_id' => ['nullable', 'integer', Rule::exists(HrmDepartment::class, 'id')->whereNull('deleted_at')],
            'designation_id' => ['nullable', 'integer', Rule::exists(HrmDesignation::class, 'id')->whereNull('deleted_at')],
            'grade_id' => ['nullable', 'integer', Rule::exists(HrmGrade::class, 'id')->whereNull('deleted_at')],
            'employment_type_id' => ['nullable', 'integer', Rule::exists(HrmEmploymentType::class, 'id')->whereNull('deleted_at')],
            'primary_branch_id' => ['nullable', 'integer', $this->companyExists('branches')],
            'reporting_manager_id' => ['nullable', 'integer', Rule::exists(HrmEmployee::class, 'id')->whereNull('deleted_at')],
            'cost_centre_id' => ['nullable', 'integer', Rule::exists(HrmCostCentre::class, 'id')->whereNull('deleted_at')],
        ];
    }
}
