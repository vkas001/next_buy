<?php

declare(strict_types=1);

namespace Ibiz\Modules\Pharmacy\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PharmDispenseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'patient_party_profile_id' => $this->patient_party_profile_id,
            'dispense_no' => $this->dispense_no,
            'dispensed_at' => $this->dispensed_at?->toISOString(),
            'status' => $this->status,
            'total_minor' => $this->total_minor,
            'lines' => $this->whenLoaded('lines', fn () => PharmDispenseLineResource::collection($this->lines)->resolve()),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
