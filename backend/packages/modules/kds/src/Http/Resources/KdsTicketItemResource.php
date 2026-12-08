<?php

declare(strict_types=1);

namespace Ibiz\Modules\Kds\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class KdsTicketItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ticket_id' => $this->ticket_id,
            'name' => $this->name,
            'quantity' => (float) $this->quantity,
            'note' => $this->note,
            'status' => $this->status,
            'fired_at' => $this->fired_at?->toISOString(),
            'ready_at' => $this->ready_at?->toISOString(),
        ];
    }
}
