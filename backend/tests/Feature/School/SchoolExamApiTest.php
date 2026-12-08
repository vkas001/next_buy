<?php

declare(strict_types=1);

namespace Tests\Feature\School;

use Tests\TenantTestCase;

/**
 * School examinations: exam + subject schemes, bulk marks recording
 * (idempotent, range-checked) and the results roster.
 */
class SchoolExamApiTest extends TenantTestCase
{
    use InteractsWithSchoolCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installSchoolModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
        $this->grantSchoolPermissionsToManagementUser();
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_examinations_and_exam_subjects_crud(): void
    {
        $examinationId = $this->createExamination('TERM-1');
        $subjectId = $this->createSubject('MATH');

        $create = $this->authCompany()->postJson('/api/company/school/exam-subjects', [
            'examination_id' => $examinationId,
            'subject_id' => $subjectId,
            'max_marks' => 100,
            'pass_marks' => 40,
        ]);

        $create->assertCreated();
        $create->assertJsonPath('data.subject_id', $subjectId);
        $examSubjectId = (int) $create->json('data.id');

        // A second scheme for the same subject in the same exam is rejected.
        $this->authCompany()->postJson('/api/company/school/exam-subjects', [
            'examination_id' => $examinationId,
            'subject_id' => $subjectId,
            'max_marks' => 50,
        ])->assertStatus(422)->assertJsonValidationErrors('subject_id');

        $this->authCompany()->getJson('/api/company/school/exam-subjects?examination_id='.$examinationId)
            ->assertOk()
            ->assertJsonFragment(['id' => $examSubjectId]);
    }

    public function test_marks_are_recorded_and_results_report_pass_fail(): void
    {
        $examSubjectId = $this->seedExamSubject();

        $students = [$this->createStudent('ADM-1'), $this->createStudent('ADM-2'), $this->createStudent('ADM-3')];

        $record = $this->authCompany()->postJson("/api/company/school/exam-subjects/{$examSubjectId}/marks", [
            'records' => [
                ['student_id' => $students[0], 'marks' => 80],
                ['student_id' => $students[1], 'marks' => 35],
                ['student_id' => $students[2], 'marks' => 55],
            ],
        ]);

        $record->assertOk()->assertJsonPath('data.created', 3);

        $results = $this->authCompany()->getJson("/api/company/school/exam-subjects/{$examSubjectId}/results");
        $results->assertOk();

        $byStudent = collect($results->json('data.marks'))->keyBy('student_id');
        $this->assertSame('pass', $byStudent[$students[0]]['status']);
        $this->assertSame('fail', $byStudent[$students[1]]['status']);
        $this->assertSame(80.0, (float) $byStudent[$students[0]]['marks']);

        // Re-recording the same subject updates rather than duplicating.
        $this->authCompany()->postJson("/api/company/school/exam-subjects/{$examSubjectId}/marks", [
            'records' => [
                ['student_id' => $students[0], 'marks' => 90],
            ],
        ])->assertOk()->assertJsonPath('data.updated', 1);

        $this->assertCount(
            3,
            $this->authCompany()->getJson("/api/company/school/exam-subjects/{$examSubjectId}/results")->json('data.marks'),
        );
    }

    public function test_marks_outside_the_scheme_range_are_rejected(): void
    {
        $examSubjectId = $this->seedExamSubject();
        $studentId = $this->createStudent('ADM-9');

        $this->authCompany()->postJson("/api/company/school/exam-subjects/{$examSubjectId}/marks", [
            'records' => [
                ['student_id' => $studentId, 'marks' => 120],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('marks');
    }

    public function test_absent_students_are_recorded_without_a_mark(): void
    {
        $examSubjectId = $this->seedExamSubject();
        $studentId = $this->createStudent('ADM-ABS');

        $this->authCompany()->postJson("/api/company/school/exam-subjects/{$examSubjectId}/marks", [
            'records' => [
                ['student_id' => $studentId, 'is_absent' => true],
            ],
        ])->assertOk()->assertJsonPath('data.created', 1);

        $results = $this->authCompany()->getJson("/api/company/school/exam-subjects/{$examSubjectId}/results");
        $this->assertSame('absent', $results->json('data.marks.0.status'));
    }

    private function seedExamSubject(): int
    {
        $examinationId = $this->createExamination('TERM-'.uniqid());
        $subjectId = $this->createSubject('SUB-'.uniqid());

        return (int) $this->authCompany()->postJson('/api/company/school/exam-subjects', [
            'examination_id' => $examinationId,
            'subject_id' => $subjectId,
            'max_marks' => 100,
            'pass_marks' => 40,
        ])->json('data.id');
    }

    private function createExamination(string $code): int
    {
        return (int) $this->authCompany()->postJson('/api/company/school/examinations', [
            'name' => 'Examination '.$code,
            'code' => $code,
            'term' => 'Term 1',
        ])->assertCreated()->json('data.id');
    }

    private function createSubject(string $code): int
    {
        return (int) $this->authCompany()->postJson('/api/company/school/subjects', [
            'name' => 'Subject '.$code,
            'code' => $code,
        ])->assertCreated()->json('data.id');
    }

    private function createStudent(string $admissionNo): int
    {
        return (int) $this->authCompany()->postJson('/api/company/school/students', [
            'admission_no' => $admissionNo,
        ])->assertCreated()->json('data.id');
    }
}
