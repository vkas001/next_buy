<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospital\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HospAdmissionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'patient_id' => $this->patient_id,
            'bed_id' => $this->bed_id,
            'practitioner_id' => $this->practitioner_id,
            'encounter_id' => $this->encounter_id,
            'admitted_at' => $this->admitted_at?->toISOString(),
            'discharged_at' => $this->discharged_at?->toISOString(),
            'status' => $this->status,
            'diagnosis' => $this->diagnosis,
            'notes' => $this->notes,
            'daily_rate_minor' => (int) $this->daily_rate_minor,
            'patient' => $this->whenLoaded('patient', fn () => $this->patient ? [
                'id' => $this->patient->id,
                'patient_no' => $this->patient->patient_no,
            ] : null),
            'bed' => $this->whenLoaded('bed', fn () => $this->bed ? [
                'id' => $this->bed->id,
                'number' => $this->bed->number,
                'category' => $this->bed->category,
            ] : null),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
