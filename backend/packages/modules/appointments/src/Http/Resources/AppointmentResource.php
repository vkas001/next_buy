<?php

declare(strict_types=1);

namespace Ibiz\Modules\Appointments\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AppointmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'appointment_no' => $this->appointment_no,
            'party_profile_id' => $this->party_profile_id,
            'subject_type' => $this->subject_type,
            'subject_id' => $this->subject_id,
            'department_id' => $this->department_id,
            'resource_id' => $this->resource_id,
            'slot_id' => $this->slot_id,
            'visit_type_id' => $this->visit_type_id,
            'appointment_date' => $this->appointment_date?->toDateString(),
            'start_time' => $this->start_time,
            'end_time' => $this->end_time,
            'status' => $this->status,
            'payment_status' => $this->payment_status,
            'source' => $this->source,
            'is_revisit' => (bool) $this->is_revisit,
            'allow_overbook' => (bool) $this->allow_overbook,
            'fee_minor' => $this->fee_minor,
            'discount_minor' => $this->discount_minor,
            'paid_minor' => $this->paid_minor,
            'complaint' => $this->complaint,
            'notes' => $this->notes,
            'metadata' => $this->metadata ?? [],
            'cancelled_reason' => $this->cancelled_reason,
            'checked_in_at' => $this->checked_in_at?->toISOString(),
            'started_at' => $this->started_at?->toISOString(),
            'completed_at' => $this->completed_at?->toISOString(),
            'cancelled_at' => $this->cancelled_at?->toISOString(),
            'is_no_show' => $this->status === 'scheduled'
                && $this->appointment_date !== null
                && $this->appointment_date->isPast(),
            'department' => $this->whenLoaded('department', fn () => $this->department ? [
                'id' => $this->department->id,
                'name' => $this->department->name,
                'code' => $this->department->code,
            ] : null),
            'resource' => $this->whenLoaded('resource', fn () => $this->resource ? [
                'id' => $this->resource->id,
                'name' => $this->resource->name,
                'resource_type' => $this->resource->resource_type,
                'code' => $this->resource->code,
            ] : null),
            'visit_type' => $this->whenLoaded('visitType', fn () => $this->visitType ? [
                'id' => $this->visitType->id,
                'name' => $this->visitType->name,
                'slug' => $this->visitType->slug,
            ] : null),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
