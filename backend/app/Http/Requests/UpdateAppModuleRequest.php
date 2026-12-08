<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAppModuleRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'key' => ['sometimes', 'string', 'max:255', Rule::unique('app_modules', 'key')->ignore($this->route('appModule'))],
            'module_key' => ['nullable', 'string', 'max:100', 'regex:/^[a-z0-9_-]+$/'],
            'display_name' => ['sometimes', 'string', 'max:255'],
            'component_name' => ['sometimes', 'string', 'max:255'],
            'icon' => ['nullable', 'string', 'max:100'],
            'realms' => ['nullable', 'array'],
            'realms.*' => ['in:central,tenant,company'],
            'permission' => ['nullable', 'string', 'max:255'],
            'is_system' => ['boolean'],
            'is_active' => ['boolean'],
            'bundle_url' => ['nullable', 'url', 'max:500'],
            'version' => ['nullable', 'string', 'max:50'],
            'min_kernel_version' => ['nullable', 'string', 'max:50'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
