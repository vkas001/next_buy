<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Http\Requests;

use Closure;
use Ibiz\Modules\Masters\Services\CompanyMoneyPrecision;
use Illuminate\Foundation\Http\FormRequest;

class CreatePaymentIntentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('payment-gateway:payment:create') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'gateway' => ['required', 'string', 'exists:gateway_definitions,key'],
            'amount' => ['required', 'integer', 'min:1', $this->scaledUnitAmountRule()],
            'currency' => ['sometimes', 'string', 'size:3'],
            'description' => ['sometimes', 'string', 'max:500'],
            'return_url' => ['required_unless:gateway,manual', 'nullable', 'url'],
            'failure_url' => ['sometimes', 'url'],
            'customer_name' => ['sometimes', 'string', 'max:255'],
            'customer_email' => ['sometimes', 'email', 'max:255'],
            'customer_phone' => ['sometimes', 'string', 'max:20'],
            'payable_type' => ['sometimes', 'string'],
            'payable_id' => ['sometimes', 'integer'],
            'payable_purpose' => ['sometimes', 'string', 'max:100'],
        ];
    }

    /**
     * The amount arrives as a scaled-unit (minor-unit) integer for the active
     * company. Reject a value that is not exactly representable at the company's
     * money precision (R58) instead of silently treating major units as minor.
     */
    private function scaledUnitAmountRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (config('tenant.company_id') === null) {
                return;
            }

            try {
                $precision = app(CompanyMoneyPrecision::class)->current();
            } catch (\Throwable) {
                return;
            }

            $amount = (int) $value;

            if ($precision->roundToPosting($amount) !== $amount) {
                $fail('The amount is not a valid scaled-unit amount for this company\'s money precision.');
            }
        };
    }
}
