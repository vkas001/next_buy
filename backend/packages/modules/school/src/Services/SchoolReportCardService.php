<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Services;

use Ibiz\Modules\School\Models\SchoolAttendance;
use Ibiz\Modules\School\Models\SchoolAttendanceSetting;
use Ibiz\Modules\School\Models\SchoolExamination;
use Ibiz\Modules\School\Models\SchoolExamMark;
use Ibiz\Modules\School\Models\SchoolExamSubject;
use Ibiz\Modules\School\Models\SchoolStudent;
use Illuminate\Support\Collection;

/**
 * Builds printable report cards for an examination: per-student subject marks
 * graded against the exam's scheme (else the default scale), overall
 * percentage/grade, rank, and an attendance summary. Server-authoritative —
 * the caller renders the returned payload (masters/Browsershot in the full
 * plan; the company API returns JSON the portal prints).
 */
class SchoolReportCardService
{
    public function __construct(private readonly SchoolGradingService $grading) {}

    /**
     * @return array{examination: array<string, mixed>, bands: array<int, array<string, mixed>>, report_cards: array<int, array<string, mixed>>}
     */
    public function forExamination(SchoolExamination $examination, ?int $sectionId = null): array
    {
        $bands = $this->grading->bandsFor($examination->gradingScheme);

        $examSubjects = SchoolExamSubject::query()
            ->with('subject')
            ->where('examination_id', $examination->id)
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        $examSubjectIds = $examSubjects->pluck('id')->all();

        $marksByStudent = SchoolExamMark::query()
            ->whereIn('exam_subject_id', $examSubjectIds)
            ->get()
            ->groupBy('student_id');

        $students = $this->resolveStudents($sectionId, array_keys($marksByStudent->all()), $examSubjectIds);

        $attendanceByStudent = $this->attendanceSummary($students->pluck('id')->all());

        $cards = $students->map(function (SchoolStudent $student) use ($examSubjects, $marksByStudent, $bands, $attendanceByStudent): array {
            $studentMarks = $marksByStudent->get($student->id, collect())->keyBy('exam_subject_id');

            return $this->buildCard($student, $examSubjects, $studentMarks, $bands, $attendanceByStudent[$student->id] ?? null);
        })->values()->all();

        $this->assignRanks($cards);

        return [
            'examination' => [
                'id' => $examination->id,
                'name' => $examination->name,
                'code' => $examination->code,
                'term' => $examination->term,
                'grading_scheme_id' => $examination->grading_scheme_id,
            ],
            'bands' => $bands,
            'report_cards' => $cards,
        ];
    }

    /**
     * @param  array<int, int|string>  $markedStudentIds
     * @param  array<int, int>  $examSubjectIds
     * @return Collection<int, SchoolStudent>
     */
    private function resolveStudents(?int $sectionId, array $markedStudentIds, array $examSubjectIds): Collection
    {
        if ($sectionId !== null) {
            return SchoolStudent::query()
                ->where('section_id', $sectionId)
                ->where('is_active', true)
                ->orderBy('roll_no')
                ->orderBy('admission_no')
                ->get();
        }

        return SchoolStudent::query()
            ->whereIn('id', $markedStudentIds)
            ->orderBy('admission_no')
            ->get();
    }

    /**
     * @param  Collection<int, SchoolExamSubject>  $examSubjects
     * @param  Collection<int|string, SchoolExamMark>  $studentMarks
     * @param  array<int, array<string, mixed>>  $bands
     * @param  array<string, mixed>|null  $attendance
     * @return array<string, mixed>
     */
    private function buildCard(SchoolStudent $student, $examSubjects, $studentMarks, array $bands, ?array $attendance): array
    {
        $subjects = [];
        $totalMarks = 0.0;
        $totalFull = 0.0;
        $passed = null;

        foreach ($examSubjects as $examSubject) {
            /** @var SchoolExamMark|null $mark */
            $mark = $studentMarks->get($examSubject->id);

            if ($mark === null) {
                continue;
            }

            $full = (float) ($examSubject->max_marks ?? 0);
            $absent = (bool) $mark->is_absent;
            $marks = $mark->marks !== null ? (float) $mark->marks : null;
            $percentage = (! $absent && $marks !== null && $full > 0) ? round($marks / $full * 100, 2) : null;
            $grade = $this->grading->gradeFor($percentage, $bands);

            $pass = $absent ? false
                : ($examSubject->pass_marks === null ? null : $marks !== null && $marks >= (float) $examSubject->pass_marks);

            if (! $absent && $marks !== null) {
                $totalMarks += $marks;
                $totalFull += $full;
            } elseif ($absent) {
                $totalFull += $full;
            }

            if ($pass !== null) {
                $passed = ($passed ?? true) && $pass;
            }

            $subjects[] = [
                'exam_subject_id' => $examSubject->id,
                'subject' => $examSubject->subject?->name,
                'subject_code' => $examSubject->subject?->code,
                'full_marks' => $full,
                'pass_marks' => $examSubject->pass_marks !== null ? (float) $examSubject->pass_marks : null,
                'marks' => $marks,
                'is_absent' => $absent,
                'percentage' => $percentage,
                'letter' => $grade['letter'],
                'gpa' => $grade['gpa'],
                'remark' => $grade['remark'],
                'passed' => $pass,
            ];
        }

        $overallPercentage = $totalFull > 0 ? round($totalMarks / $totalFull * 100, 2) : null;
        $overallGrade = $this->grading->gradeFor($overallPercentage, $bands);

        return [
            'student_id' => $student->id,
            'admission_no' => $student->admission_no,
            'roll_no' => $student->roll_no,
            'subjects' => $subjects,
            'total_marks' => round($totalMarks, 2),
            'full_marks' => round($totalFull, 2),
            'percentage' => $overallPercentage,
            'letter' => $overallGrade['letter'],
            'gpa' => $overallGrade['gpa'],
            'remark' => $overallGrade['remark'],
            'passed' => $passed,
            'rank' => null,
            'attendance' => $attendance,
        ];
    }

    /**
     * @param  array<int, int|string>  $studentIds
     * @return array<int, array{present_days: int, absent_days: int, recorded_days: int}>
     */
    private function attendanceSummary(array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }

        $setting = SchoolAttendanceSetting::query()->first();
        $countLateAsPresent = $setting?->count_late_as_present ?? true;

        $presentStatuses = [SchoolAttendance::STATUS_PRESENT, SchoolAttendance::STATUS_EXCUSED];
        if ($countLateAsPresent) {
            $presentStatuses[] = SchoolAttendance::STATUS_LATE;
        }

        $rows = SchoolAttendance::query()
            ->whereIn('student_id', $studentIds)
            ->get(['student_id', 'status']);

        $summary = [];
        foreach ($rows as $row) {
            $id = (int) $row->student_id;
            $summary[$id] ??= ['present_days' => 0, 'absent_days' => 0, 'recorded_days' => 0];
            $summary[$id]['recorded_days']++;

            if (in_array($row->status, $presentStatuses, true)) {
                $summary[$id]['present_days']++;
            } elseif ($row->status === SchoolAttendance::STATUS_ABSENT) {
                $summary[$id]['absent_days']++;
            }
        }

        return $summary;
    }

    /**
     * Rank by percentage desc, then student_id asc; ties share a rank (1,1,3).
     *
     * @param  array<int, array<string, mixed>>  $cards
     */
    private function assignRanks(array &$cards): void
    {
        $order = $cards;
        usort($order, function (array $a, array $b): int {
            $pa = $a['percentage'];
            $pb = $b['percentage'];
            if ($pa === $pb) {
                return $a['student_id'] <=> $b['student_id'];
            }
            if ($pa === null) {
                return 1;
            }
            if ($pb === null) {
                return -1;
            }

            return $pb <=> $pa;
        });

        $rankByStudent = [];
        $lastPercentage = null;
        $lastRank = 0;
        foreach ($order as $index => $card) {
            $percentage = $card['percentage'];
            $rank = ($lastPercentage !== null && $percentage === $lastPercentage) ? $lastRank : $index + 1;
            $rankByStudent[$card['student_id']] = $rank;
            $lastPercentage = $percentage;
            $lastRank = $rank;
        }

        foreach ($cards as &$card) {
            $card['rank'] = $rankByStudent[$card['student_id']] ?? null;
        }
    }
}
