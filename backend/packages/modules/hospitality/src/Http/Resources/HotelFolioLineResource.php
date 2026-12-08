<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospitality\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HotelFolioLineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'folio_id' => $this->folio_id,
            'description' => $this->description,
            'quantity' => $this->quantity,
            'unit_price_minor' => (int) $this->unit_price_minor,
            'amount_minor' => (int) $this->amount_minor,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
