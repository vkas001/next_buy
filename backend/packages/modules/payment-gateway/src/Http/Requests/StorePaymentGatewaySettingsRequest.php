<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePaymentGatewaySettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('payment-gateway:settings:manage') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'gateway_definition_key' => ['required', 'string', 'exists:gateway_definitions,key'],
            'credentials' => ['required', 'array'],
            'credentials.secret_key' => ['sometimes', 'string'],
            'credentials.product_code' => ['sometimes', 'string'],
            'credentials.merchant_id' => ['sometimes', 'string'],
            'credentials.app_id' => ['sometimes', 'string'],
            'credentials.app_name' => ['sometimes', 'string'],
            'credentials.password' => ['sometimes', 'string'],
            'credentials.base_url' => ['sometimes', 'url'],
            'credentials.credential_pfx_path' => ['sometimes', 'string'],
            'credentials.credential_pfx_pass' => ['sometimes', 'string'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
