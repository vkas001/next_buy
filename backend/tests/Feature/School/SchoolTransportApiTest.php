<?php

declare(strict_types=1);

namespace Tests\Feature\School;

use Tests\TenantTestCase;

/**
 * School transport (company tier): route + stop CRUD, student assignment and
 * the UNIQUE(student_id, route_id) guarantee.
 */
class SchoolTransportApiTest extends TenantTestCase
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
            'name' => 'Grade 2',
            'code' => 'G2-'.$admissionNo,
        ]);
        $class->assertCreated();

        $student = $this->authCompany()->postJson('/api/company/school/students', [
            'admission_no' => $admissionNo,
            'class_id' => (int) $class->json('data.id'),
        ]);
        $student->assertCreated();

        return (int) $student->json('data.id');
    }

    public function test_transport_route_and_stop_crud(): void
    {
        $route = $this->authCompany()->postJson('/api/company/school/transport-routes', [
            'name' => 'North Route',
            'code' => 'NR-1',
            'fee_minor' => 150000,
        ]);
        $route->assertCreated()->assertJsonFragment(['code' => 'NR-1', 'fee_minor' => 150000]);
        $routeId = (int) $route->json('data.id');

        $stop = $this->authCompany()->postJson('/api/company/school/transport-stops', [
            'route_id' => $routeId,
            'name' => 'Main Gate',
            'sequence' => 1,
            'pickup_time' => '07:00',
            'drop_time' => '16:00',
        ]);
        $stop->assertCreated()->assertJsonFragment(['route_id' => $routeId, 'sequence' => 1]);
        $stopId = (int) $stop->json('data.id');

        $this->authCompany()->getJson('/api/company/school/transport-stops?route_id='.$routeId)
            ->assertOk()
            ->assertJsonFragment(['id' => $stopId]);

        $this->authCompany()->putJson('/api/company/school/transport-routes/'.$routeId, [
            'name' => 'North Route Express',
            'code' => 'NR-1',
            'fee_minor' => 175000,
        ])->assertOk()->assertJsonFragment(['name' => 'North Route Express']);
    }

    public function test_a_student_is_assigned_to_transport_only_once_per_route(): void
    {
        $studentId = $this->seedStudent('ADM-T1');

        $route = $this->authCompany()->postJson('/api/company/school/transport-routes', [
            'name' => 'South Route',
            'code' => 'SR-1',
            'fee_minor' => 120000,
        ]);
        $route->assertCreated();
        $routeId = (int) $route->json('data.id');

        $stop = $this->authCompany()->postJson('/api/company/school/transport-stops', [
            'route_id' => $routeId,
            'name' => 'City Center',
            'sequence' => 1,
        ]);
        $stop->assertCreated();
        $stopId = (int) $stop->json('data.id');

        $assignment = $this->authCompany()->postJson('/api/company/school/transport-assignments', [
            'student_id' => $studentId,
            'route_id' => $routeId,
            'stop_id' => $stopId,
        ]);
        $assignment->assertCreated()
            ->assertJsonFragment(['student_id' => $studentId, 'route_id' => $routeId, 'stop_id' => $stopId]);
        $assignmentId = (int) $assignment->json('data.id');

        // A second assignment for the same student + route is rejected.
        $this->authCompany()->postJson('/api/company/school/transport-assignments', [
            'student_id' => $studentId,
            'route_id' => $routeId,
        ])->assertStatus(422);

        $this->authCompany()->getJson('/api/company/school/transport-assignments?student_id='.$studentId)
            ->assertOk()
            ->assertJsonFragment(['id' => $assignmentId, 'route_id' => $routeId]);

        $this->authCompany()->deleteJson('/api/company/school/transport-assignments/'.$assignmentId)->assertOk();
    }
}
