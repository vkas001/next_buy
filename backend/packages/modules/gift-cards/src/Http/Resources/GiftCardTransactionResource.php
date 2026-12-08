<?php

declare(strict_types=1);

namespace Ibiz\Modules\GiftCards\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GiftCardTransactionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'gift_card_id' => (int) $this->gift_card_id,
            'type' => $this->type,
            'amount_minor' => (int) $this->amount_minor,
            'balance_after_minor' => (int) $this->balance_after_minor,
            'reference' => $this->reference,
            'narration' => $this->narration,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
