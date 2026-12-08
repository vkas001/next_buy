<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class InstallAppModuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Validate central-admin install requests.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'tenant_ids' => ['nullable', 'array'],
            'tenant_ids.*' => ['string'],
            'company_ids' => ['nullable', 'array'],
            'company_ids.*' => ['integer'],
            'force_features' => ['nullable', 'boolean'],
        ];
    }
}
