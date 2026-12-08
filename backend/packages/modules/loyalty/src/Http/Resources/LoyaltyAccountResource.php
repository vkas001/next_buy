<?php

declare(strict_types=1);

namespace Ibiz\Modules\Loyalty\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LoyaltyAccountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'party_profile_id' => $this->party_profile_id,
            'account_no' => $this->account_no,
            'name' => $this->name,
            'tier' => $this->tier,
            'lifetime_points' => (int) $this->lifetime_points,
            'current_points' => (int) $this->current_points,
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
