<?php

namespace App\Http\Requests\Tenant\Company;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTaxSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'enable_vat' => 'boolean',
            'tin' => 'nullable|string|max:255',
            'additional_tax_caption' => 'nullable|string|max:255',
            'default_tax_rate_1' => 'nullable|numeric|min:0|max:100',
            'default_tax_rate_2' => 'nullable|numeric|min:0|max:100',
            'is_active' => 'boolean',
        ];
    }
}
