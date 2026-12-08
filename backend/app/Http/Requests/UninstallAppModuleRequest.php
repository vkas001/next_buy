<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UninstallAppModuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'tenant_ids' => ['nullable', 'array'],
            'tenant_ids.*' => ['string'],
            'hard' => ['nullable', 'boolean'],
            'force' => ['nullable', 'boolean'],
        ];
    }
}
