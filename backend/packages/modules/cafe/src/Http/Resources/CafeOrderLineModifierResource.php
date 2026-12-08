<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CafeOrderLineModifierResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_line_id' => $this->order_line_id,
            'modifier_id' => $this->modifier_id,
            'name' => $this->name,
            'price_delta_minor' => (int) $this->price_delta_minor,
        ];
    }
}
