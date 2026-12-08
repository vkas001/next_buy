<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GatewayDefinitionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'key' => $this->key,
            'display_name' => $this->display_name,
            'protocol' => $this->protocol,
            'description' => $this->description,
            'checkout_method' => $this->checkout_method,
            'mobile_protocol' => $this->mobile_protocol,
            'amount_format' => $this->amount_format,
            'amount_divisor' => $this->amount_divisor,
            'refund_type' => $this->refund_type,
            'group' => $this->group,
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
        ];
    }
}
