<?php

declare(strict_types=1);

namespace Tests\Feature\School;

use Ibiz\Modules\School\Models\SchoolAttendance;
use Tests\TenantTestCase;

/**
 * S1 — school module (company tier): catalogs CRUD, student creation/enrollment,
 * single + bulk attendance capture, the unique-per-student-per-day guarantee,
 * and route registration under api/company/school.
 */
class SchoolModuleApiTest extends TenantTestCase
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

    private function seedClass(string $code = 'G1'): int
    {
        $response = $this->authCompany()->postJson('/api/company/school/classes', [
            'name' => 'Grade 1',
            'code' => $code,
        ]);
        $response->assertCreated();

        return (int) $response->json('data.id');
    }

    private function seedSection(int $classId, string $name = 'A'): int
    {
        $response = $this->authCompany()->postJson('/api/company/school/sections', [
            'class_id' => $classId,
            'name' => $name,
            'capacity' => 40,
        ]);
        $response->assertCreated();

        return (int) $response->json('data.id');
    }

    private function seedStudent(int $classId, int $sectionId, string $admissionNo, ?string $rollNo = null): int
    {
        $response = $this->authCompany()->postJson('/api/company/school/students', [
            'admission_no' => $admissionNo,
            'class_id' => $classId,
            'section_id' => $sectionId,
            'roll_no' => $rollNo,
        ]);
        $response->assertCreated();

        return (int) $response->json('data.id');
    }

    public function test_catalogs_crud_is_functional(): void
    {
        $year = $this->authCompany()->postJson('/api/company/school/academic-years', [
            'name' => '2026/27',
            'start_date' => '2026-04-01',
            'end_date' => '2027-03-31',
            'is_active' => true,
        ]);
        $year->assertCreated()->assertJsonFragment(['name' => '2026/27']);

        $classId = $this->seedClass();

        $subject = $this->authCompany()->postJson('/api/company/school/subjects', [
            'name' => 'Mathematics',
            'code' => 'MATH',
        ]);
        $subject->assertCreated();
        $subjectId = (int) $subject->json('data.id');

        $sectionId = $this->seedSection($classId);

        $link = $this->authCompany()->postJson('/api/company/school/section-subjects', [
            'section_id' => $sectionId,
            'subject_id' => $subjectId,
        ]);
        $link->assertCreated()->assertJsonFragment(['section_id' => $sectionId]);

        $this->authCompany()->putJson('/api/company/school/classes/'.$classId, [
            'name' => 'Grade One',
            'code' => 'G1',
        ])->assertOk()->assertJsonFragment(['name' => 'Grade One']);

        $this->authCompany()->getJson('/api/company/school/sections')
            ->assertOk()
            ->assertJsonFragment(['id' => $sectionId]);
    }

    public function test_a_student_is_created_and_enrolled(): void
    {
        $classId = $this->seedClass();
        $sectionId = $this->seedSection($classId);

        $student = $this->authCompany()->postJson('/api/company/school/students', [
            'admission_no' => 'ADM-001',
            'class_id' => $classId,
            'section_id' => $sectionId,
            'roll_no' => '1',
            'guardian_name' => 'Guardian One',
            'guardian_phone' => '9800000000',
        ]);

        $student->assertCreated()->assertJsonPath('data.admission_no', 'ADM-001');
        $studentId = (int) $student->json('data.id');

        // Re-enroll into a fresh section via the explicit enroll action.
        $otherSection = $this->seedSection($classId, 'B');

        $this->authCompany()->postJson("/api/company/school/students/{$studentId}/enroll", [
            'class_id' => $classId,
            'section_id' => $otherSection,
            'roll_no' => '2',
        ])->assertOk()->assertJsonFragment(['section_id' => $otherSection, 'roll_no' => '2']);
    }

    public function test_bulk_attendance_marking_and_roster(): void
    {
        $classId = $this->seedClass();
        $sectionId = $this->seedSection($classId);
        $first = $this->seedStudent($classId, $sectionId, 'ADM-101', '1');
        $second = $this->seedStudent($classId, $sectionId, 'ADM-102', '2');

        $response = $this->authCompany()->postJson('/api/company/school/attendance/bulk', [
            'date' => '2026-05-01',
            'section_id' => $sectionId,
            'records' => [
                ['student_id' => $first, 'status' => 'present'],
                ['student_id' => $second, 'status' => 'absent'],
            ],
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.created', 2);
        $response->assertJsonPath('data.total', 2);

        $roster = $this->authCompany()->getJson("/api/company/school/sections/{$sectionId}/roster?date=2026-05-01");
        $roster->assertOk();
        $roster->assertJsonFragment(['id' => $first, 'attendance_status' => 'present']);
        $roster->assertJsonFragment(['id' => $second, 'attendance_status' => 'absent']);
    }

    public function test_attendance_is_unique_per_student_per_day(): void
    {
        $classId = $this->seedClass();
        $sectionId = $this->seedSection($classId);
        $studentId = $this->seedStudent($classId, $sectionId, 'ADM-201', '1');

        $this->authCompany()->postJson('/api/company/school/attendance', [
            'student_id' => $studentId,
            'section_id' => $sectionId,
            'date' => '2026-05-02',
            'status' => 'present',
        ])->assertCreated();

        $this->authCompany()->postJson('/api/company/school/attendance', [
            'student_id' => $studentId,
            'section_id' => $sectionId,
            'date' => '2026-05-02',
            'status' => 'late',
        ])->assertCreated();

        $this->withinCompany(function () use ($studentId): void {
            $count = SchoolAttendance::query()
                ->where('student_id', $studentId)
                ->where('date', '2026-05-02')
                ->count();

            $this->assertSame(1, $count);
            $this->assertSame('late', SchoolAttendance::query()
                ->where('student_id', $studentId)
                ->where('date', '2026-05-02')
                ->value('status'));
        });
    }

    public function test_routes_are_registered_under_the_school_prefix(): void
    {
        $response = $this->getJson('/api/company/school/classes');

        $this->assertNotEquals(404, $response->getStatusCode());
    }
}
