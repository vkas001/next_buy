<?php

declare(strict_types=1);

namespace Ibiz\Modules\Bar\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BarTabResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'table_id' => $this->table_id,
            'name' => $this->name,
            'opened_at' => $this->opened_at?->toISOString(),
            'closed_at' => $this->closed_at?->toISOString(),
            'status' => $this->status,
            'terminal_id' => $this->terminal_id,
            'reservation_id' => $this->reservation_id,
            'total_minor' => (int) $this->total_minor,
            'orders' => BarOrderResource::collection($this->whenLoaded('orders')),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
