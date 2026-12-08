<?php

declare(strict_types=1);

namespace Ibiz\Modules\GamingZone\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GzMemberResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'party_profile_id' => $this->party_profile_id,
            'membership_no' => $this->membership_no,
            'name' => $this->name,
            'balance_minor' => (int) $this->balance_minor,
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
