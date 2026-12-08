<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Http\Requests;

use Ibiz\Modules\Hrm\Http\Requests\Concerns\ValidatesHrmInput;
use Ibiz\Modules\Hrm\Models\HrmDepartment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDepartmentRequest extends FormRequest
{
    use ValidatesHrmInput;

    /**
     * Authorization is route-level (`permission:hrm:department:create`).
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
            'code' => ['required', 'string', 'max:60', Rule::unique(HrmDepartment::class, 'code')->whereNull('deleted_at')],
            'parent_id' => ['nullable', 'integer', Rule::exists(HrmDepartment::class, 'id')->whereNull('deleted_at')],
            'branch_id' => ['nullable', 'integer', $this->companyExists('branches')],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ];
    }
}
