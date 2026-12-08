<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PurchaseModuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('payment-gateway:module:purchase') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'app_module_plan_id' => ['required', 'integer', 'exists:app_module_plans,id'],
            'gateway' => ['required', 'string', 'exists:gateway_definitions,key'],
            'return_url' => ['required', 'url'],
            'failure_url' => ['sometimes', 'url'],
        ];
    }
}
