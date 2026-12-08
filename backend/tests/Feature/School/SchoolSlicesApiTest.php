<?php

declare(strict_types=1);

namespace Tests\Feature\School;

use Ibiz\Modules\School\Models\SchoolAttendance;
use Ibiz\Modules\School\Models\SchoolAttendanceSetting;
use Ibiz\Modules\School\Models\SchoolStudentEnrollment;

/**
 * S10 school slices: (1) grading schemes + report cards, (2) promotion /
 * rollover over a real student_enrollments table, (3) attendance settings +
 * leave approval + holidays, (4) the admissions funnel skeleton.
 */
class SchoolSlicesApiTest extends SchoolTenantTestCase
{
    use InteractsWithSchoolCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installSchoolModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase((int) $this->company->id);
        $this->grantSchoolPermissionsToManagementUser();
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    // --- (1) Grading schemes + report cards ---------------------------------

    public function test_grading_scheme_crud_and_report_cards(): void
    {
        $schemeId = (int) $this->authCompany()->postJson('/api/company/school/grading-schemes', [
            'name' => 'Nepal Default',
            'code' => 'NP-DEFAULT',
            'bands' => [
                ['min_percent' => 50, 'max_percent' => 100, 'gpa' => 4.0, 'letter' => 'PASS'],
                ['min_percent' => 0, 'max_percent' => 49.99, 'gpa' => 0.0, 'letter' => 'FAIL'],
            ],
        ])->assertCreated()->assertJsonPath('data.code', 'NP-DEFAULT')->json('data.id');

        // A band whose max < min is rejected.
        $this->authCompany()->postJson('/api/company/school/grading-schemes', [
            'name' => 'Broken',
            'code' => 'BROKEN',
            'bands' => [['min_percent' => 90, 'max_percent' => 10, 'letter' => 'X']],
        ])->assertStatus(422)->assertJsonValidationErrors('bands');

        $examinationId = $this->createExamination('TERM-'.uniqid(), $schemeId);
        $subjectId = $this->createSubject('MATH-'.uniqid());
        $examSubjectId = (int) $this->authCompany()->postJson('/api/company/school/exam-subjects', [
            'examination_id' => $examinationId,
            'subject_id' => $subjectId,
            'max_marks' => 100,
            'pass_marks' => 40,
        ])->assertCreated()->json('data.id');

        $classId = $this->seedClass();
        $sectionId = $this->seedSection($classId);
        $students = [
            $this->seedStudent($classId, $sectionId, 'ADM-R1'),
            $this->seedStudent($classId, $sectionId, 'ADM-R2'),
            $this->seedStudent($classId, $sectionId, 'ADM-R3'),
        ];

        $this->authCompany()->postJson("/api/company/school/exam-subjects/{$examSubjectId}/marks", [
            'records' => [
                ['student_id' => $students[0], 'marks' => 80],
                ['student_id' => $students[1], 'marks' => 35],
                ['student_id' => $students[2], 'marks' => 55],
            ],
        ])->assertOk();

        $cards = $this->authCompany()
            ->getJson("/api/company/school/examinations/{$examinationId}/report-cards?section_id={$sectionId}")
            ->assertOk()
            ->json('data.report_cards');

        $byStudent = collect($cards)->keyBy('student_id');

        $this->assertSame('PASS', $byStudent[$students[0]]['letter']);
        $this->assertSame('FAIL', $byStudent[$students[1]]['letter']);
        $this->assertSame(80.0, (float) $byStudent[$students[0]]['total_marks']);
        $this->assertSame(1, $byStudent[$students[0]]['rank']);
        $this->assertSame(2, $byStudent[$students[2]]['rank']);
        $this->assertSame(3, $byStudent[$students[1]]['rank']);
        $this->assertTrue($byStudent[$students[0]]['passed']);
        $this->assertFalse($byStudent[$students[1]]['passed']);
    }

    // --- (2) Promotion / rollover -------------------------------------------

    public function test_promotion_rolls_enrollments_forward_and_graduates(): void
    {
        $sourceYear = $this->createYear('2026/27', '2026-04-01', '2027-03-31', true);
        $targetYear = $this->createYear('2027/28', '2027-04-01', '2028-03-31', false);

        $grade1 = $this->seedClass('G1', 'Grade 1', 1);
        $grade2 = $this->seedClass('G2', 'Grade 2', 2);
        $section1 = $this->seedSection($grade1, 'A');
        $section2 = $this->seedSection($grade2, 'A');

        // Grade 1 student promotes into Grade 2 (section cloned); Grade 2 student graduates.
        $promoting = $this->seedStudent($grade1, $section1, 'ADM-P1');
        $leaving = $this->seedStudent($grade2, $section2, 'ADM-P2');

        $this->authCompany()->postJson("/api/company/school/students/{$promoting}/enroll", [
            'class_id' => $grade1, 'section_id' => $section1, 'roll_no' => '1',
        ])->assertOk();

        $this->authCompany()->postJson("/api/company/school/students/{$leaving}/enroll", [
            'class_id' => $grade2, 'section_id' => $section2, 'roll_no' => '1',
        ])->assertOk();

        $result = $this->authCompany()->postJson("/api/company/school/academic-years/{$sourceYear}/promote", [
            'target_academic_year_id' => $targetYear,
        ])->assertOk()->json('data');

        $this->assertSame(1, $result['promoted']);
        $this->assertSame(1, $result['graduated']);
        // The Grade 2 target section already exists, so promotion reuses it.
        $this->assertSame(0, $result['sections_created']);

        $this->withinCompany(function () use ($promoting, $leaving, $targetYear, $grade2): void {
            $newEnrollment = SchoolStudentEnrollment::query()
                ->where('student_id', $promoting)
                ->where('academic_year_id', $targetYear)
                ->first();

            $this->assertNotNull($newEnrollment);
            $this->assertSame(SchoolStudentEnrollment::STATUS_ACTIVE, $newEnrollment->status);
            $this->assertSame($grade2, (int) $newEnrollment->section->class_id);

            $this->assertSame(
                SchoolStudentEnrollment::STATUS_PROMOTED,
                SchoolStudentEnrollment::query()
                    ->where('student_id', $promoting)
                    ->where('academic_year_id', '!=', $targetYear)
                    ->value('status'),
            );

            $this->assertSame(
                SchoolStudentEnrollment::STATUS_GRADUATED,
                SchoolStudentEnrollment::query()
                    ->where('student_id', $leaving)
                    ->value('status'),
            );
        });

        $this->authCompany()->getJson("/api/company/school/students/{$promoting}/enrollments")
            ->assertOk()
            ->assertJsonFragment(['academic_year_id' => $targetYear, 'status' => 'active']);
    }

    // --- (3) Attendance settings + leave + holidays --------------------------

    public function test_attendance_settings_policy_thresholds(): void
    {
        $settings = new SchoolAttendanceSetting([
            'late_after_minutes' => 10,
            'grace_minutes' => 0,
            'half_day_below_minutes' => 120,
            'min_present_minutes' => 240,
        ]);

        $this->assertSame(SchoolAttendance::STATUS_ABSENT, $settings->deriveStatus(0));
        $this->assertSame(SchoolAttendance::STATUS_HALF_DAY, $settings->deriveStatus(60));
        $this->assertSame(SchoolAttendance::STATUS_PRESENT, $settings->deriveStatus(300));
        $this->assertSame(SchoolAttendance::STATUS_LATE, $settings->deriveStatus(300, 20));
    }

    public function test_attendance_settings_and_leave_approval_chain(): void
    {
        $this->authCompany()->putJson('/api/company/school/attendance-settings', [
            'mode' => 'daily',
            'min_present_minutes' => 240,
            'half_day_below_minutes' => 120,
            'count_late_as_present' => false,
        ])->assertOk()->assertJsonPath('data.min_present_minutes', 240);

        $this->authCompany()->getJson('/api/company/school/attendance-settings')
            ->assertOk()
            ->assertJsonPath('data.mode', 'daily')
            ->assertJsonPath('data.count_late_as_present', false);

        $classId = $this->seedClass();
        $sectionId = $this->seedSection($classId);
        $studentId = $this->seedStudent($classId, $sectionId, 'ADM-L1');

        // A non-working holiday inside the range must not be marked leave.
        $this->authCompany()->postJson('/api/company/school/holidays', [
            'name' => 'Founders Day',
            'date' => '2026-05-05',
            'is_working_day' => false,
        ])->assertCreated();

        $leaveId = (int) $this->authCompany()->postJson('/api/company/school/attendance-leave-requests', [
            'student_id' => $studentId,
            'from_date' => '2026-05-04',
            'to_date' => '2026-05-06',
            'reason' => 'Sick',
            'approver_employee_ids' => [11, 12],
        ])->assertCreated()->assertJsonCount(2, 'data.approvals')->json('data.id');

        // First level approves; the request stays pending.
        $this->authCompany()->postJson("/api/company/school/attendance-leave-requests/{$leaveId}/decide", [
            'decision' => 'approved',
        ])->assertOk()->assertJsonPath('data.status', 'pending');

        // Second (final) level approves; the request settles and days become leave.
        $this->authCompany()->postJson("/api/company/school/attendance-leave-requests/{$leaveId}/decide", [
            'decision' => 'approved',
        ])->assertOk()->assertJsonPath('data.status', 'approved');

        $this->withinCompany(function () use ($studentId): void {
            $this->assertSame('leave', SchoolAttendance::query()
                ->where('student_id', $studentId)->where('date', '2026-05-04')->value('status'));
            $this->assertSame('leave', SchoolAttendance::query()
                ->where('student_id', $studentId)->where('date', '2026-05-06')->value('status'));
            $this->assertNull(SchoolAttendance::query()
                ->where('student_id', $studentId)->where('date', '2026-05-05')->first());
        });
    }

    public function test_single_level_leave_approval(): void
    {
        $classId = $this->seedClass();
        $sectionId = $this->seedSection($classId);
        $studentId = $this->seedStudent($classId, $sectionId, 'ADM-L2');

        $leaveId = (int) $this->authCompany()->postJson('/api/company/school/attendance-leave-requests', [
            'student_id' => $studentId,
            'from_date' => '2026-06-01',
            'to_date' => '2026-06-01',
        ])->assertCreated()->json('data.id');

        $this->authCompany()->postJson("/api/company/school/attendance-leave-requests/{$leaveId}/decide", [
            'decision' => 'approved',
        ])->assertOk()->assertJsonPath('data.status', 'approved');
    }

    // --- (4) Admissions funnel ----------------------------------------------

    public function test_admissions_funnel_skeleton(): void
    {
        $enquiryId = (int) $this->authCompany()->postJson('/api/company/school/admission-enquiries', [
            'person_name' => 'Aarav Sharma',
            'guardian_name' => 'Ram Sharma',
            'phone' => '9800000001',
            'source' => 'website',
        ])->assertCreated()->assertJsonPath('data.status', 'new')->json('data.id');

        $classId = $this->seedClass();

        $application = $this->authCompany()->postJson('/api/company/school/admission-applications', [
            'enquiry_id' => $enquiryId,
            'person_name' => 'Aarav Sharma',
            'guardian_name' => 'Ram Sharma',
            'guardian_phone' => '9800000001',
            'class_id' => $classId,
        ])->assertCreated();

        $applicationId = (int) $application->json('data.id');
        $this->assertSame('applied', $application->json('data.status'));
        $this->assertNotEmpty($application->json('data.applicant_no'));

        $this->authCompany()->putJson("/api/company/school/admission-applications/{$applicationId}", [
            'enquiry_id' => $enquiryId,
            'person_name' => 'Aarav Sharma',
            'status' => 'offered',
        ])->assertOk()->assertJsonPath('data.status', 'offered');

        $this->authCompany()->getJson('/api/company/school/admission-applications?status=offered')
            ->assertOk()
            ->assertJsonFragment(['id' => $applicationId]);
    }

    // --- Helpers ------------------------------------------------------------

    private function createYear(string $name, string $start, string $end, bool $active): int
    {
        return (int) $this->authCompany()->postJson('/api/company/school/academic-years', [
            'name' => $name,
            'start_date' => $start,
            'end_date' => $end,
            'is_active' => $active,
        ])->assertCreated()->json('data.id');
    }

    private function seedClass(string $code = 'G1', string $name = 'Grade 1', int $sortOrder = 0): int
    {
        return (int) $this->authCompany()->postJson('/api/company/school/classes', [
            'name' => $name,
            'code' => $code,
            'sort_order' => $sortOrder,
        ])->assertCreated()->json('data.id');
    }

    private function seedSection(int $classId, string $name = 'A'): int
    {
        return (int) $this->authCompany()->postJson('/api/company/school/sections', [
            'class_id' => $classId,
            'name' => $name,
            'capacity' => 40,
        ])->assertCreated()->json('data.id');
    }

    private function seedStudent(int $classId, int $sectionId, string $admissionNo): int
    {
        return (int) $this->authCompany()->postJson('/api/company/school/students', [
            'admission_no' => $admissionNo,
            'class_id' => $classId,
            'section_id' => $sectionId,
        ])->assertCreated()->json('data.id');
    }

    private function createExamination(string $code, ?int $schemeId = null): int
    {
        return (int) $this->authCompany()->postJson('/api/company/school/examinations', [
            'name' => 'Examination '.$code,
            'code' => $code,
            'grading_scheme_id' => $schemeId,
        ])->assertCreated()->json('data.id');
    }

    private function createSubject(string $code): int
    {
        return (int) $this->authCompany()->postJson('/api/company/school/subjects', [
            'name' => 'Subject '.$code,
            'code' => $code,
        ])->assertCreated()->json('data.id');
    }
}
