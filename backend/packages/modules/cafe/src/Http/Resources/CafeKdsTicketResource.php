<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CafeKdsTicketResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $anchored = $this->served_at ?? $this->ready_at ?? $this->started_at ?? $this->fired_at;
        $elapsed = $anchored !== null ? (int) abs(now()->diffInSeconds($anchored)) : null;

        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'station_id' => $this->station_id,
            'ticket_no' => $this->ticket_no,
            'status' => $this->status,
            'order_no' => $this->whenLoaded('order', fn () => $this->order?->order_no),
            'elapsed_seconds' => $elapsed,
            'fired_at' => $this->fired_at?->toISOString(),
            'started_at' => $this->started_at?->toISOString(),
            'ready_at' => $this->ready_at?->toISOString(),
            'served_at' => $this->served_at?->toISOString(),
            'station' => new CafeStationResource($this->whenLoaded('station')),
            'items' => CafeKdsTicketItemResource::collection($this->whenLoaded('items')),
        ];
    }
}
