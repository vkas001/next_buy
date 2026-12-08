<?php

declare(strict_types=1);

namespace Ibiz\Modules\Recruitment\Http\Resources;

use Ibiz\Modules\Recruitment\Models\RecOffer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin RecOffer */
class OfferResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'applicant_id' => $this->applicant_id,
            'requisition_id' => $this->requisition_id,
            'compensation_summary' => $this->compensation_summary,
            'status' => $this->status,
            'offered_on' => $this->offered_on?->toDateString(),
            'responded_on' => $this->responded_on?->toDateString(),
            'expires_on' => $this->expires_on?->toDateString(),
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
