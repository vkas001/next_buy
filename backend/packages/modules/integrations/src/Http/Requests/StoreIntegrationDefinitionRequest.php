<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Http\Requests;

use Ibiz\Modules\Integrations\Enums\ProviderCapability;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreIntegrationDefinitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'key' => ['required', 'string', 'regex:/^[a-z0-9_]+$/', 'max:100', 'unique:integration_definitions,key'],
            'display_name' => ['required', 'string', 'max:150'],
            'family' => ['sometimes', 'string', 'max:64'],
            'protocol' => ['nullable', 'string', 'max:64'],
            'vendor' => ['nullable', 'string', 'max:64'],
            'capabilities' => ['sometimes', 'array'],
            'capabilities.*' => [Rule::enum(ProviderCapability::class)],
            'auth_type' => ['sometimes', 'string', 'max:32'],
            'config_schema' => ['nullable', 'array'],
            'default_config' => ['nullable', 'array'],
            'version' => ['sometimes', 'string', 'max:20'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer'],
        ];
    }
}
