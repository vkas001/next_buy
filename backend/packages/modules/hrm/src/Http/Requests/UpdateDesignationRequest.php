<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Http\Requests;

use Ibiz\Modules\Hrm\Models\HrmDepartment;
use Ibiz\Modules\Hrm\Models\HrmDesignation;
use Ibiz\Modules\Hrm\Models\HrmGrade;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDesignationRequest extends FormRequest
{
    /**
     * Authorization is route-level (`permission:hrm:designation:manage`).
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
            'title' => ['sometimes', 'required', 'string', 'max:150'],
            'code' => ['sometimes', 'required', 'string', 'max:60', Rule::unique(HrmDesignation::class, 'code')->ignore($id)->whereNull('deleted_at')],
            'grade_id' => ['nullable', 'integer', Rule::exists(HrmGrade::class, 'id')->whereNull('deleted_at')],
            'department_id' => ['nullable', 'integer', Rule::exists(HrmDepartment::class, 'id')->whereNull('deleted_at')],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
