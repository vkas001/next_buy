<?php

declare(strict_types=1);

namespace Ibiz\Modules\GamingZone\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GzSessionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'session_no' => $this->session_no,
            'station_id' => $this->station_id,
            'member_id' => $this->member_id,
            'started_at' => $this->started_at?->toISOString(),
            'ended_at' => $this->ended_at?->toISOString(),
            'rate_per_hour_minor' => (int) $this->rate_per_hour_minor,
            'amount_minor' => (int) $this->amount_minor,
            'status' => $this->status,
            'station' => $this->whenLoaded('station', fn () => $this->station ? [
                'id' => $this->station->id,
                'name' => $this->station->name,
                'code' => $this->station->code,
                'station_type' => $this->station->station_type,
                'status' => $this->station->status,
            ] : null),
            'member' => $this->whenLoaded('member', fn () => $this->member ? [
                'id' => $this->member->id,
                'name' => $this->member->name,
                'membership_no' => $this->member->membership_no,
                'balance_minor' => (int) $this->member->balance_minor,
            ] : null),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
