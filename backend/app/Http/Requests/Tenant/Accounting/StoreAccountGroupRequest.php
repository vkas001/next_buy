<?php

namespace App\Http\Requests\Tenant\Accounting;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAccountGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('account_groups', 'name')],
            'alias' => ['nullable', 'string', 'max:255', Rule::unique('account_groups', 'alias')],
            'code' => ['nullable', 'string', 'max:50', Rule::unique('account_groups', 'code')],
            'description' => ['nullable', 'string'],
            'group_nature' => ['required', 'in:asset,liability,equity,income,expense'],
            'normal_balance_type' => ['required', 'in:D,C'],
            'parent_id' => ['nullable', 'exists:account_groups,id'],
            'display_order' => ['nullable', 'integer', 'min:0'],
            'is_default' => ['boolean'],
        ];
    }
}
