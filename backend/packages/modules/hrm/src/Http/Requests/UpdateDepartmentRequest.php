<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Http\Requests;

use Ibiz\Modules\Hrm\Http\Requests\Concerns\ValidatesHrmInput;
use Ibiz\Modules\Hrm\Models\HrmDepartment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDepartmentRequest extends FormRequest
{
    use ValidatesHrmInput;

    /**
     * Authorization is route-level (`permission:hrm:department:edit`).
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
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'code' => ['sometimes', 'required', 'string', 'max:60', Rule::unique(HrmDepartment::class, 'code')->ignore($id)->whereNull('deleted_at')],
            'parent_id' => ['nullable', 'integer', Rule::exists(HrmDepartment::class, 'id')->whereNot('id', $id)->whereNull('deleted_at')],
            'branch_id' => ['nullable', 'integer', $this->companyExists('branches')],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ];
    }
}
