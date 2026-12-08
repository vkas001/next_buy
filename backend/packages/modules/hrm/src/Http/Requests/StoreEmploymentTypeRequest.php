<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Http\Requests;

use Ibiz\Modules\Hrm\Models\HrmEmploymentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEmploymentTypeRequest extends FormRequest
{
    /**
     * Authorization is route-level (`permission:hrm:employment_type:manage`).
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
            'name' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:60', Rule::unique(HrmEmploymentType::class, 'code')->whereNull('deleted_at')],
            'is_paid' => ['sometimes', 'boolean'],
            'leave_eligible' => ['sometimes', 'boolean'],
            'payroll_eligible' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
