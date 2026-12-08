<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospital\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HospLabOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_no' => $this->order_no,
            'patient_id' => $this->patient_id,
            'encounter_id' => $this->encounter_id,
            'ordered_at' => $this->ordered_at?->toISOString(),
            'status' => $this->status,
            'notes' => $this->notes,
            'total_minor' => (int) $this->total_minor,
            'patient' => $this->whenLoaded('patient', fn () => $this->patient ? [
                'id' => $this->patient->id,
                'patient_no' => $this->patient->patient_no,
            ] : null),
            'lines' => HospLabOrderLineResource::collection($this->whenLoaded('lines')),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
