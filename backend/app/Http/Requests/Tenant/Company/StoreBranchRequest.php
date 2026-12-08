<?php

namespace App\Http\Requests\Tenant\Company;

use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBranchRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255', Rule::unique(Branch::class, 'name')],
            'code' => 'nullable|string|max:50',
            'country' => 'nullable|string|max:255',
            'state' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
            'address_line_1' => 'nullable|string|max:255',
            'address_line_2' => 'nullable|string|max:255',
            'pincode' => 'nullable|string|max:20',
            'phone_number' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'fax' => 'nullable|string|max:50',
            'website' => 'nullable|url|max:255',
            'is_main' => 'boolean',
            'is_active' => 'boolean',
            'is_warehouse' => 'boolean',
        ];
    }

    public function messages(): array
    {
        return [
            'name.unique' => 'A branch with this name already exists.',
        ];
    }
}
