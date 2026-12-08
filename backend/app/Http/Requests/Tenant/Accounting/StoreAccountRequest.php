<?php

namespace App\Http\Requests\Tenant\Accounting;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAccountRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255', Rule::unique('accounts', 'name')],
            'code' => ['nullable', 'string', 'max:50', Rule::unique('accounts', 'code')],
            'alias' => ['nullable', 'string', 'max:255', Rule::unique('accounts', 'alias')],
            'print_name' => ['nullable', 'string', 'max:255'],
            'account_group_id' => ['nullable', 'exists:account_groups,id'],
            'default_balance_type' => ['required', 'in:D,C'],
            'is_active' => ['boolean'],
            'notes' => ['nullable', 'string'],
            'address_line_1' => ['nullable', 'string', 'max:255'],
            'address_line_2' => ['nullable', 'string', 'max:255'],
            'tax_number' => ['nullable', 'string', 'max:255'],
            'phone_number' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'website' => ['nullable', 'url', 'max:255'],
            'fax' => ['nullable', 'string', 'max:255'],
            'contact_person_name' => ['nullable', 'string', 'max:255'],
            'contact_person_number' => ['nullable', 'string', 'max:255'],
            'tin_number' => ['nullable', 'string', 'max:255'],
        ];
    }
}
