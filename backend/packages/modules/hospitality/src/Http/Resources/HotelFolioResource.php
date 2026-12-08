<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospitality\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HotelFolioResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'folio_no' => $this->folio_no,
            'guest_party_profile_id' => $this->guest_party_profile_id,
            'reservation_id' => $this->reservation_id,
            'room_id' => $this->room_id,
            'status' => $this->status,
            'opened_at' => $this->opened_at?->toISOString(),
            'closed_at' => $this->closed_at?->toISOString(),
            'total_minor' => (int) $this->total_minor,
            'sales_document_id' => $this->sales_document_id,
            'room' => $this->whenLoaded('room', fn () => $this->room ? [
                'id' => $this->room->id,
                'number' => $this->room->number,
                'floor' => $this->room->floor,
                'status' => $this->room->status,
            ] : null),
            'lines' => $this->whenLoaded('lines', fn () => HotelFolioLineResource::collection($this->lines)->resolve()),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
