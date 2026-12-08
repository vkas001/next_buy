<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class VerifyPaymentIntentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Auth handled by middleware + callback resolution
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'pidx' => ['sometimes', 'string'],
            'transaction_id' => ['sometimes', 'string'],
            'purchase_order_id' => ['sometimes', 'string'],
            'transaction_uuid' => ['sometimes', 'string'],
            'status' => ['sometimes', 'string'],
            'total_amount' => ['sometimes', 'numeric'],
            'amount' => ['sometimes', 'numeric'],
            'ref_id' => ['sometimes', 'string'],
            'data' => ['sometimes', 'string'], // Base64 from eSewa
            'signature' => ['sometimes', 'string'],
            'token' => ['sometimes', 'string'],
            'TXNID' => ['sometimes', 'string'],
            'REFERENCEID' => ['sometimes', 'string'],
            'TXNAMT' => ['sometimes', 'string'],
            'STATUS' => ['sometimes', 'string'],
        ];
    }
}
