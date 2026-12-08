<?php

declare(strict_types=1);

namespace Tests\Feature\School;

use Tests\TenantTestCase;

/**
 * School hostel (company tier): hostel + room CRUD, capacity-guarded bed
 * allocation and vacancy releasing the bed.
 */
class SchoolHostelApiTest extends TenantTestCase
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

    private function seedStudent(string $admissionNo): int
    {
        $class = $this->authCompany()->postJson('/api/company/school/classes', [
            'name' => 'Grade 3',
            'code' => 'G3-'.$admissionNo,
        ]);
        $class->assertCreated();

        $student = $this->authCompany()->postJson('/api/company/school/students', [
            'admission_no' => $admissionNo,
            'class_id' => (int) $class->json('data.id'),
        ]);
        $student->assertCreated();

        return (int) $student->json('data.id');
    }

    public function test_hostel_and_room_crud(): void
    {
        $hostel = $this->authCompany()->postJson('/api/company/school/hostels', [
            'name' => 'Boys Hostel',
            'code' => 'BH-1',
            'type' => 'boys',
        ]);
        $hostel->assertCreated()->assertJsonFragment(['code' => 'BH-1', 'type' => 'boys']);
        $hostelId = (int) $hostel->json('data.id');

        $room = $this->authCompany()->postJson('/api/company/school/hostel-rooms', [
            'hostel_id' => $hostelId,
            'room_no' => '101',
            'capacity' => 2,
        ]);
        $room->assertCreated()
            ->assertJsonFragment(['room_no' => '101', 'capacity' => 2, 'occupied' => 0, 'available' => 2]);
        $roomId = (int) $room->json('data.id');

        // Duplicate room number within the hostel is rejected.
        $this->authCompany()->postJson('/api/company/school/hostel-rooms', [
            'hostel_id' => $hostelId,
            'room_no' => '101',
            'capacity' => 3,
        ])->assertStatus(422);

        $this->authCompany()->getJson('/api/company/school/hostel-rooms?hostel_id='.$hostelId)
            ->assertOk()
            ->assertJsonFragment(['id' => $roomId]);
    }

    public function test_allocation_respects_capacity_and_vacancy_frees_a_bed(): void
    {
        $firstStudent = $this->seedStudent('ADM-H1');
        $secondStudent = $this->seedStudent('ADM-H2');

        $hostel = $this->authCompany()->postJson('/api/company/school/hostels', [
            'name' => 'Girls Hostel',
            'code' => 'GH-1',
            'type' => 'girls',
        ]);
        $hostel->assertCreated();
        $hostelId = (int) $hostel->json('data.id');

        $room = $this->authCompany()->postJson('/api/company/school/hostel-rooms', [
            'hostel_id' => $hostelId,
            'room_no' => '201',
            'capacity' => 1,
        ]);
        $room->assertCreated();
        $roomId = (int) $room->json('data.id');

        $allocation = $this->authCompany()->postJson('/api/company/school/hostel-allocations', [
            'student_id' => $firstStudent,
            'room_id' => $roomId,
            'allocated_on' => '2026-06-01',
        ]);
        $allocation->assertCreated()
            ->assertJsonFragment(['student_id' => $firstStudent, 'room_id' => $roomId, 'is_active' => true]);
        $allocationId = (int) $allocation->json('data.id');

        $this->authCompany()->getJson('/api/company/school/hostel-rooms/'.$roomId)
            ->assertOk()
            ->assertJsonPath('data.occupied', 1)
            ->assertJsonPath('data.available', 0);

        // The room is full — a second allocation is rejected.
        $this->authCompany()->postJson('/api/company/school/hostel-allocations', [
            'student_id' => $secondStudent,
            'room_id' => $roomId,
        ])->assertStatus(422);

        // Vacating frees the bed and decrements the counter.
        $this->authCompany()->postJson('/api/company/school/hostel-allocations/'.$allocationId.'/vacate', [
            'vacated_on' => '2026-06-30',
        ])->assertOk()->assertJsonFragment(['is_active' => false, 'vacated_on' => '2026-06-30']);

        $this->authCompany()->getJson('/api/company/school/hostel-rooms/'.$roomId)
            ->assertOk()
            ->assertJsonPath('data.occupied', 0)
            ->assertJsonPath('data.available', 1);

        // The freed bed can now be allocated to another student.
        $this->authCompany()->postJson('/api/company/school/hostel-allocations', [
            'student_id' => $secondStudent,
            'room_id' => $roomId,
        ])->assertCreated();
    }
}
