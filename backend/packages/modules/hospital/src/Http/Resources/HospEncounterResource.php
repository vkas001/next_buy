<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospital\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HospEncounterResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'patient_id' => $this->patient_id,
            'practitioner_id' => $this->practitioner_id,
            'appointment_id' => $this->appointment_id,
            'type' => $this->type,
            'encounter_at' => $this->encounter_at?->toISOString(),
            'complaint' => $this->complaint,
            'diagnosis' => $this->diagnosis,
            'vitals' => $this->vitals ?? [],
            'fee_minor' => $this->fee_minor,
            'status' => $this->status,
            'closed_at' => $this->closed_at?->toISOString(),
            'patient' => $this->whenLoaded('patient', fn () => $this->patient ? [
                'id' => $this->patient->id,
                'patient_no' => $this->patient->patient_no,
            ] : null),
            'practitioner' => $this->whenLoaded('practitioner', fn () => $this->practitioner ? [
                'id' => $this->practitioner->id,
                'name' => $this->practitioner->name,
                'specialty' => $this->practitioner->specialty,
            ] : null),
            'prescriptions' => $this->whenLoaded('prescriptions', fn () => $this->prescriptions
                ->map(fn ($prescription): array => [
                    'id' => $prescription->id,
                    'drug_name' => $prescription->drug_name,
                    'dosage' => $prescription->dosage,
                    'frequency' => $prescription->frequency,
                    'duration' => $prescription->duration,
                    'instructions' => $prescription->instructions,
                ])
                ->all()),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
