<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Services;

use Ibiz\Modules\School\Models\SchoolExamMark;
use Ibiz\Modules\School\Models\SchoolExamSubject;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Exam marks capture. Recording is idempotent per (exam_subject_id, student_id)
 * and validates each mark against the subject's `max_marks` — marks are
 * academic numbers, never money.
 */
class SchoolExamService
{
    /**
     * Record a subject's marks for a set of students in one transaction.
     *
     * @param  array<int, array<string, mixed>>  $records
     * @return array{created: int, updated: int, total: int}
     */
    public function recordMarks(SchoolExamSubject $examSubject, array $records, ?int $enteredBy): array
    {
        $max = (float) $examSubject->max_marks;

        foreach ($records as $record) {
            if (($record['is_absent'] ?? false) === true) {
                continue;
            }

            $marks = $record['marks'] ?? null;

            if ($marks === null) {
                throw ValidationException::withMessages([
                    'marks' => ['A mark (or is_absent) is required for every student.'],
                ]);
            }

            if ((float) $marks < 0 || (float) $marks > $max) {
                throw ValidationException::withMessages([
                    'marks' => ["Marks must be between 0 and {$max} for this subject."],
                ]);
            }
        }

        return DB::connection('company')->transaction(function () use ($examSubject, $records, $enteredBy): array {
            $created = 0;
            $updated = 0;

            foreach ($records as $record) {
                $studentId = (int) $record['student_id'];
                $isAbsent = (bool) ($record['is_absent'] ?? false);

                $values = [
                    'marks' => $isAbsent ? null : $record['marks'],
                    'is_absent' => $isAbsent,
                    'remarks' => $record['remarks'] ?? null,
                    'entered_by' => $enteredBy,
                ];

                $existing = SchoolExamMark::query()
                    ->where('exam_subject_id', $examSubject->id)
                    ->where('student_id', $studentId)
                    ->first();

                if ($existing !== null) {
                    $existing->update($values);
                    $updated++;

                    continue;
                }

                SchoolExamMark::query()->create(array_merge($values, [
                    'exam_subject_id' => $examSubject->id,
                    'student_id' => $studentId,
                ]));
                $created++;
            }

            return ['created' => $created, 'updated' => $updated, 'total' => count($records)];
        });
    }
}
