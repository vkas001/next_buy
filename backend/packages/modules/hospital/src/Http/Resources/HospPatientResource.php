<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospital\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HospPatientResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'party_profile_id' => $this->party_profile_id,
            'patient_no' => $this->patient_no,
            'dob' => $this->dob?->toDateString(),
            'gender' => $this->gender,
            'blood_group' => $this->blood_group,
            'emergency_contact' => $this->emergency_contact,
            'allergies' => $this->allergies,
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
