<?php

declare(strict_types=1);

namespace Tests\Feature\School;

use Tests\TenantTestCase;

/**
 * School timetable (company tier): slot CRUD, the list-by-section endpoint and
 * the UNIQUE(section_id, day_of_week, period_no) guarantee.
 */
class SchoolTimetableApiTest extends TenantTestCase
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

    private function seedSection(): int
    {
        $class = $this->authCompany()->postJson('/api/company/school/classes', [
            'name' => 'Grade 1',
            'code' => 'G1',
        ]);
        $class->assertCreated();

        $section = $this->authCompany()->postJson('/api/company/school/sections', [
            'class_id' => (int) $class->json('data.id'),
            'name' => 'A',
            'capacity' => 40,
        ]);
        $section->assertCreated();

        return (int) $section->json('data.id');
    }

    public function test_timetable_is_unique_per_section_day_and_period(): void
    {
        $sectionId = $this->seedSection();

        $subject = $this->authCompany()->postJson('/api/company/school/subjects', [
            'name' => 'Mathematics',
            'code' => 'MATH',
        ]);
        $subject->assertCreated();
        $subjectId = (int) $subject->json('data.id');

        $slot = $this->authCompany()->postJson('/api/company/school/timetable', [
            'section_id' => $sectionId,
            'day_of_week' => 1,
            'period_no' => 1,
            'start_time' => '09:00',
            'end_time' => '09:45',
            'subject_id' => $subjectId,
            'room' => 'R1',
        ]);
        $slot->assertCreated()
            ->assertJsonFragment(['section_id' => $sectionId, 'period_no' => 1, 'room' => 'R1']);

        // Same section/day/period is rejected (UNIQUE index → 422).
        $this->authCompany()->postJson('/api/company/school/timetable', [
            'section_id' => $sectionId,
            'day_of_week' => 1,
            'period_no' => 1,
            'start_time' => '09:00',
            'end_time' => '09:45',
            'room' => 'R2',
        ])->assertStatus(422);

        // A different period for the same day is fine.
        $this->authCompany()->postJson('/api/company/school/timetable', [
            'section_id' => $sectionId,
            'day_of_week' => 1,
            'period_no' => 2,
            'start_time' => '09:45',
            'end_time' => '10:30',
            'room' => 'R1',
        ])->assertCreated();
    }

    public function test_timetable_lists_by_section_and_crud(): void
    {
        $sectionId = $this->seedSection();

        $created = $this->authCompany()->postJson('/api/company/school/timetable', [
            'section_id' => $sectionId,
            'day_of_week' => 2,
            'period_no' => 1,
            'start_time' => '10:00',
            'end_time' => '10:45',
            'room' => 'R3',
        ]);
        $created->assertCreated();
        $slotId = (int) $created->json('data.id');

        $this->authCompany()->getJson('/api/company/school/timetable?section_id='.$sectionId)
            ->assertOk()
            ->assertJsonFragment(['id' => $slotId, 'section_id' => $sectionId]);

        $this->authCompany()->putJson('/api/company/school/timetable/'.$slotId, [
            'section_id' => $sectionId,
            'day_of_week' => 2,
            'period_no' => 1,
            'start_time' => '10:00',
            'end_time' => '10:45',
            'room' => 'R4',
        ])->assertOk()->assertJsonFragment(['room' => 'R4']);

        $this->authCompany()->deleteJson('/api/company/school/timetable/'.$slotId)->assertOk();
    }
}
