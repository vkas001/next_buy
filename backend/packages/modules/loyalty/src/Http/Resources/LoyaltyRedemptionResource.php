<?php

declare(strict_types=1);

namespace Ibiz\Modules\Loyalty\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LoyaltyRedemptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'loyalty_account_id' => (int) $this->loyalty_account_id,
            'loyalty_reward_id' => $this->loyalty_reward_id === null ? null : (int) $this->loyalty_reward_id,
            'points_spent' => (int) $this->points_spent,
            'discount_minor' => (int) $this->discount_minor,
            'sales_document_id' => $this->sales_document_id === null ? null : (int) $this->sales_document_id,
            'status' => $this->status,
            'voucher_id' => $this->voucher_id === null ? null : (int) $this->voucher_id,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
