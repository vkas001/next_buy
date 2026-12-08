<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SchoolAttendanceLeaveRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'student_id' => $this->student_id,
            'student_admission_no' => $this->whenLoaded('student', fn () => $this->student?->admission_no),
            'from_date' => $this->from_date?->format('Y-m-d'),
            'to_date' => $this->to_date?->format('Y-m-d'),
            'reason' => $this->reason,
            'status' => $this->status,
            'decided_by' => $this->decided_by,
            'decided_at' => $this->decided_at?->toISOString(),
            'approvals' => $this->whenLoaded('approvals', fn () => $this->approvals->map(fn ($approval): array => [
                'id' => $approval->id,
                'level' => (int) $approval->level,
                'approver_employee_id' => $approval->approver_employee_id,
                'status' => $approval->status,
                'decided_by' => $approval->decided_by,
                'decided_at' => $approval->decided_at?->toISOString(),
            ])->all()),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
