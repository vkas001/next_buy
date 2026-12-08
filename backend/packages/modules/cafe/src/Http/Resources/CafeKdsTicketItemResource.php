<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CafeKdsTicketItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ticket_id' => $this->ticket_id,
            'order_line_id' => $this->order_line_id,
            'name' => $this->name,
            'quantity' => (string) $this->quantity,
            'notes' => $this->notes,
        ];
    }
}
