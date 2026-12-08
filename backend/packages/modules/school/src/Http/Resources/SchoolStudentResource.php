<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SchoolStudentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'party_profile_id' => $this->party_profile_id,
            'admission_no' => $this->admission_no,
            'class_id' => $this->class_id,
            'class_name' => $this->whenLoaded('schoolClass', fn () => $this->schoolClass?->name),
            'section_id' => $this->section_id,
            'section_name' => $this->whenLoaded('section', fn () => $this->section?->name),
            'roll_no' => $this->roll_no,
            'guardian_name' => $this->guardian_name,
            'guardian_phone' => $this->guardian_phone,
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
