<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Http\Resources;

use Ibiz\Modules\PaymentGateway\Models\PaymentIntent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PaymentIntent */
class PaymentIntentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'scope' => $this->scope,
            'company_id' => $this->company_id,
            'tenant_id' => $this->tenant_id,
            'gateway' => $this->gateway,
            'gateway_intent_id' => $this->gateway_intent_id,
            'gateway_reference' => $this->gateway_reference,
            'gateway_transaction_id' => $this->gateway_transaction_id,
            'amount' => $this->amount,
            'captured_amount' => $this->captured_amount,
            'refunded_amount' => $this->refunded_amount,
            'currency' => $this->currency,
            'status' => $this->status,
            'failure_reason' => $this->failure_reason,
            'payable_type' => $this->payable_type,
            'payable_id' => $this->payable_id,
            'payable_purpose' => $this->payable_purpose,
            'verified_at' => $this->verified_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
