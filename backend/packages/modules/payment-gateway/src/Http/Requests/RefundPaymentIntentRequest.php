<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RefundPaymentIntentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('payment-gateway:payment:refund') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:1'],
            'reason' => ['sometimes', 'string', 'max:500'],
        ];
    }
}
