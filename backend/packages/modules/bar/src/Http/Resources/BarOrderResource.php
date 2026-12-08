<?php

declare(strict_types=1);

namespace Ibiz\Modules\Bar\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BarOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tab_id' => $this->tab_id,
            'order_no' => $this->order_no,
            'type' => $this->type,
            'terminal_id' => $this->terminal_id,
            'status' => $this->status,
            'total_minor' => (int) $this->total_minor,
            'lines' => BarOrderLineResource::collection($this->whenLoaded('lines')),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
