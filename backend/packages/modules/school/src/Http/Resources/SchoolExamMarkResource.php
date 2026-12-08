<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SchoolExamMarkResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $max = $this->examSubject?->max_marks;
        $pass = $this->examSubject?->pass_marks;

        $status = 'recorded';
        if ($this->is_absent) {
            $status = 'absent';
        } elseif ($this->marks !== null && $pass !== null) {
            $status = (float) $this->marks >= (float) $pass ? 'pass' : 'fail';
        }

        return [
            'id' => $this->id,
            'exam_subject_id' => $this->exam_subject_id,
            'student_id' => $this->student_id,
            'marks' => $this->marks !== null ? (float) $this->marks : null,
            'max_marks' => $max !== null ? (float) $max : null,
            'is_absent' => (bool) $this->is_absent,
            'status' => $status,
            'remarks' => $this->remarks,
            'student' => $this->whenLoaded('student', fn () => $this->student ? [
                'id' => $this->student->id,
                'admission_no' => $this->student->admission_no,
            ] : null),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
