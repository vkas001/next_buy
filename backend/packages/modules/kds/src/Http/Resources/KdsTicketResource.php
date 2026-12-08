<?php

declare(strict_types=1);

namespace Ibiz\Modules\Kds\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class KdsTicketResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ticket_no' => $this->ticket_no,
            'station_id' => $this->station_id,
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
            'status' => $this->status,
            'notes' => $this->notes,
            'fired_at' => $this->fired_at?->toISOString(),
            'ready_at' => $this->ready_at?->toISOString(),
            'served_at' => $this->served_at?->toISOString(),
            'station' => $this->whenLoaded('station', fn () => $this->station ? [
                'id' => $this->station->id,
                'name' => $this->station->name,
                'code' => $this->station->code,
                'station_type' => $this->station->station_type,
            ] : null),
            'items' => KdsTicketItemResource::collection($this->whenLoaded('items')),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
