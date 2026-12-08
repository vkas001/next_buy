<?php

declare(strict_types=1);

namespace Ibiz\Modules\GiftCards\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GiftCardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'card_no' => $this->card_no,
            'party_profile_id' => $this->party_profile_id,
            'type' => $this->type,
            'balance_minor' => (int) $this->balance_minor,
            'expires_on' => $this->expires_on?->toDateString(),
            'is_active' => (bool) $this->is_active,
            'note' => $this->note,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
