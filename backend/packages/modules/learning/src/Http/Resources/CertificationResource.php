<?php

declare(strict_types=1);

namespace Ibiz\Modules\Learning\Http\Resources;

use Ibiz\Modules\Learning\Models\LearnCertification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin LearnCertification */
class CertificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'hrm_employee_id' => $this->hrm_employee_id,
            'course_id' => $this->course_id,
            'title' => $this->title,
            'certificate_no' => $this->certificate_no,
            'issued_on' => $this->issued_on?->toDateString(),
            'expires_on' => $this->expires_on?->toDateString(),
            'renewal_required' => (bool) $this->renewal_required,
            'renewed_on' => $this->renewed_on?->toDateString(),
            'status' => $this->status,
            'is_expired' => $this->isExpired(),
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
