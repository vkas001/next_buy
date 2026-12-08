<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospitality\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HotelRatePlanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'room_type_id' => $this->room_type_id,
            'name' => $this->name,
            'price_minor' => (int) $this->price_minor,
            'valid_from' => $this->valid_from?->toDateString(),
            'valid_to' => $this->valid_to?->toDateString(),
            'is_active' => (bool) $this->is_active,
            'room_type' => $this->whenLoaded('roomType', fn () => $this->roomType ? [
                'id' => $this->roomType->id,
                'name' => $this->roomType->name,
                'code' => $this->roomType->code,
            ] : null),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
