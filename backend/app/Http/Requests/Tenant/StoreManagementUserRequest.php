<?php

namespace App\Http\Requests\Tenant;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreManagementUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Route middleware enforces `permission:users:create`.
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255', Rule::unique('users', 'username')],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8'],
            'is_active' => ['boolean'],
            'can_manage_all_companies' => ['boolean'],
            'assignments' => ['nullable', 'array'],
            'assignments.*.company_id' => ['required', 'integer', Rule::exists('companies', 'id')],
            'assignments.*.role_id' => ['required', 'integer', Rule::exists('roles', 'id')],
        ];
    }
}
