<?php

declare(strict_types=1);

namespace Ibiz\Modules\Bar\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BarOrderLineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'item_id' => $this->item_id,
            'description' => $this->description,
            'quantity' => (string) $this->quantity,
            'unit_price_minor' => (int) $this->unit_price_minor,
            'amount_minor' => (int) $this->amount_minor,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
