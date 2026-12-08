<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SchoolAdmissionApplicationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'enquiry_id' => $this->enquiry_id,
            'applicant_no' => $this->applicant_no,
            'person_name' => $this->person_name,
            'guardian_name' => $this->guardian_name,
            'guardian_phone' => $this->guardian_phone,
            'class_id' => $this->class_id,
            'class_name' => $this->whenLoaded('schoolClass', fn () => $this->schoolClass?->name),
            'status' => $this->status,
            'applied_on' => $this->applied_on?->format('Y-m-d'),
            'student_id' => $this->student_id,
            'notes' => $this->notes,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
