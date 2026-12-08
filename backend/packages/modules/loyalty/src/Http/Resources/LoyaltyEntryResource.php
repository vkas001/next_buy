<?php

declare(strict_types=1);

namespace Ibiz\Modules\Loyalty\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LoyaltyEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'loyalty_account_id' => (int) $this->loyalty_account_id,
            'type' => $this->type,
            'points' => (int) $this->points,
            'points_after' => (int) $this->points_after,
            'source_type' => $this->source_type,
            'source_id' => $this->source_id === null ? null : (int) $this->source_id,
            'narration' => $this->narration,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
