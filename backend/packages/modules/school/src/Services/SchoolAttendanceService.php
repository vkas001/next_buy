<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Services;

use Ibiz\Modules\School\Models\SchoolAttendance;
use Illuminate\Support\Facades\DB;

/**
 * Attendance capture: a single record and the bulk "mark a section roster for
 * a date" path. Both are idempotent per (student_id, date) — a re-mark updates
 * the existing row rather than creating a duplicate, so the UNIQUE
 * (student_id, date) index can never be violated by a normal capture.
 */
class SchoolAttendanceService
{
    /**
     * Upsert a single student's attendance for a date.
     *
     * @param  array<string, mixed>  $data
     */
    public function record(array $data): SchoolAttendance
    {
        return SchoolAttendance::query()->updateOrCreate(
            [
                'student_id' => (int) $data['student_id'],
                'date' => (string) $data['date'],
            ],
            [
                'section_id' => $data['section_id'] ?? null,
                'status' => (string) $data['status'],
                'remarks' => $data['remarks'] ?? null,
                'entered_by' => $data['entered_by'] ?? null,
            ],
        );
    }

    /**
     * Mark a roster for a date in one transaction.
     *
     * @param  array<int, array<string, mixed>>  $records
     * @return array{created: int, updated: int, total: int}
     */
    public function markSection(string $date, ?int $sectionId, array $records, ?int $enteredBy): array
    {
        return DB::connection('company')->transaction(function () use ($date, $sectionId, $records, $enteredBy): array {
            $created = 0;
            $updated = 0;

            foreach ($records as $record) {
                $studentId = (int) $record['student_id'];

                $values = [
                    'section_id' => $record['section_id'] ?? $sectionId,
                    'status' => (string) $record['status'],
                    'remarks' => $record['remarks'] ?? null,
                    'entered_by' => $enteredBy,
                ];

                $existing = SchoolAttendance::query()
                    ->where('student_id', $studentId)
                    ->where('date', $date)
                    ->first();

                if ($existing !== null) {
                    $existing->update($values);
                    $updated++;

                    continue;
                }

                SchoolAttendance::query()->create(array_merge($values, [
                    'student_id' => $studentId,
                    'date' => $date,
                ]));
                $created++;
            }

            return ['created' => $created, 'updated' => $updated, 'total' => count($records)];
        });
    }
}
