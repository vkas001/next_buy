<?php

declare(strict_types=1);

namespace Tests\Feature;

use Ibiz\Modules\Appointments\Models\ApptAppointment;
use Ibiz\Modules\Appointments\Services\AppointmentService;
use Ibiz\Modules\Masters\Database\Seeders\NumberingTypeSeeder;
use Tests\Feature\Appointments\InteractsWithAppointmentsCompany;
use Tests\TenantTestCase;

/**
 * D11 — shared appointments/bookings capability. Exercises the company-tier
 * routes under api/company/appointments/*: catalogs, numbering, lifecycle,
 * availability/conflict guards, and idempotent replay.
 */
class AppointmentsApiTest extends TenantTestCase
{
    use InteractsWithAppointmentsCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installAppointmentsModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);

        $this->withinCompany(fn () => (new NumberingTypeSeeder)->run());
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    private function seedResource(int $capacity = 1): int
    {
        $department = $this->authCompany()->postJson('/api/company/appointments/departments', [
            'name' => 'Clinic',
            'code' => 'CLINIC',
        ]);
        $department->assertCreated();
        $departmentId = $department->json('data.id');

        $resource = $this->authCompany()->postJson('/api/company/appointments/resources', [
            'department_id' => $departmentId,
            'resource_type' => 'doctor',
            'code' => 'DR-1',
            'name' => 'Dr. One',
            'capacity' => $capacity,
        ]);
        $resource->assertCreated();

        return (int) $resource->json('data.id');
    }

    public function test_catalogs_crud_is_functional(): void
    {
        $department = $this->authCompany()->postJson('/api/company/appointments/departments', [
            'name' => 'OPD',
            'code' => 'OPD',
        ]);
        $department->assertCreated()->assertJsonFragment(['code' => 'OPD']);

        $visitType = $this->authCompany()->postJson('/api/company/appointments/visit-types', [
            'name' => 'Consultation',
            'slug' => 'consultation',
            'duration_minutes' => 15,
        ]);
        $visitType->assertCreated();

        $resourceId = $this->seedResource();

        $slot = $this->authCompany()->postJson('/api/company/appointments/slots', [
            'resource_id' => $resourceId,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '12:00',
            'capacity' => 2,
        ]);
        $slot->assertCreated()->assertJsonFragment(['capacity' => 2]);

        $this->authCompany()->getJson('/api/company/appointments/resources')
            ->assertOk()
            ->assertJsonFragment(['id' => $resourceId]);
        $this->authCompany()->getJson('/api/company/appointments/resources/'.$resourceId)
            ->assertOk()
            ->assertJsonFragment(['id' => $resourceId]);
    }

    public function test_an_appointment_is_created_with_a_number_and_scheduled_status(): void
    {
        $resourceId = $this->seedResource();

        $response = $this->authCompany()->postJson('/api/company/appointments', [
            'resource_id' => $resourceId,
            'appointment_date' => '2030-01-07', // Monday
            'start_time' => '09:00',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.status', 'scheduled');
        $this->assertStringStartsWith('A', (string) $response->json('data.appointment_no'));

        $this->authCompany()->getJson('/api/company/appointments')->assertOk();
    }

    public function test_the_lifecycle_transitions_and_rejects_illegal_moves(): void
    {
        $resourceId = $this->seedResource();
        $id = $this->authCompany()->postJson('/api/company/appointments', [
            'resource_id' => $resourceId,
            'appointment_date' => '2030-01-07',
            'start_time' => '09:00',
        ])->json('data.id');

        $this->authCompany()->postJson("/api/company/appointments/{$id}/confirm")->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->authCompany()->postJson("/api/company/appointments/{$id}/check-in")->assertOk()->assertJsonPath('data.status', 'checked_in');
        $this->authCompany()->postJson("/api/company/appointments/{$id}/start")->assertOk()->assertJsonPath('data.status', 'in_progress');
        $this->authCompany()->postJson("/api/company/appointments/{$id}/complete")->assertOk()->assertJsonPath('data.status', 'completed');

        // Completed is terminal: a further transition is rejected.
        $this->authCompany()->postJson("/api/company/appointments/{$id}/start")
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');
    }

    public function test_a_single_capacity_resource_rejects_overlapping_bookings(): void
    {
        $resourceId = $this->seedResource(1);

        $this->authCompany()->postJson('/api/company/appointments', [
            'resource_id' => $resourceId,
            'appointment_date' => '2030-01-07',
            'start_time' => '09:00',
            'end_time' => '09:30',
        ])->assertCreated();

        $this->authCompany()->postJson('/api/company/appointments', [
            'resource_id' => $resourceId,
            'appointment_date' => '2030-01-07',
            'start_time' => '09:15',
            'end_time' => '09:45',
        ])->assertStatus(422)->assertJsonValidationErrors('resource_id');

        // A non-overlapping booking on the same resource is fine.
        $this->authCompany()->postJson('/api/company/appointments', [
            'resource_id' => $resourceId,
            'appointment_date' => '2030-01-07',
            'start_time' => '10:00',
            'end_time' => '10:30',
        ])->assertCreated();
    }

    public function test_create_is_idempotent_by_client_uuid(): void
    {
        $resourceId = $this->seedResource();

        $payload = [
            'resource_id' => $resourceId,
            'appointment_date' => '2030-01-07',
            'start_time' => '09:00',
            'client_uuid' => 'terminal-42-0001',
        ];

        $first = $this->authCompany()->postJson('/api/company/appointments', $payload);
        $first->assertCreated();

        $second = $this->authCompany()->postJson('/api/company/appointments', $payload);
        $second->assertOk();
        $this->assertSame($first->json('data.id'), $second->json('data.id'));

        $this->withinCompany(function (): void {
            $this->assertSame(1, ApptAppointment::query()->count());
        });
    }

    public function test_availability_reports_remaining_capacity(): void
    {
        $resourceId = $this->seedResource(2);

        $this->authCompany()->postJson('/api/company/appointments/slots', [
            'resource_id' => $resourceId,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '12:00',
            'capacity' => 2,
        ])->assertCreated();

        $this->authCompany()->postJson('/api/company/appointments', [
            'resource_id' => $resourceId,
            'appointment_date' => '2030-01-07',
            'start_time' => '09:00',
            'end_time' => '09:30',
        ])->assertCreated();

        $response = $this->authCompany()->getJson('/api/company/appointments/availability?date=2030-01-07&resource_id='.$resourceId);
        $response->assertOk();
        $this->assertSame(2, $response->json('data.slots.0.capacity'));
        $this->assertSame(1, $response->json('data.slots.0.booked'));
        $this->assertSame(1, $response->json('data.slots.0.available'));
    }

    public function test_routes_are_registered_under_the_appointments_prefix(): void
    {
        $response = $this->getJson('/api/company/appointments');

        $this->assertNotEquals(404, $response->getStatusCode());
    }

    public function test_numbering_prefix_follows_the_company_category(): void
    {
        $this->withinTenant(fn () => $this->company->update(['category' => 'hospitality']));

        $resourceId = $this->seedResource();

        $number = $this->authCompany()->postJson('/api/company/appointments', [
            'resource_id' => $resourceId,
            'appointment_date' => '2030-01-07',
            'start_time' => '09:00',
        ])->json('data.appointment_no');

        $this->assertStringStartsWith('R', (string) $number);
    }

    public function test_past_appointments_are_swept_to_no_show(): void
    {
        $resourceId = $this->seedResource();

        $id = $this->authCompany()->postJson('/api/company/appointments', [
            'resource_id' => $resourceId,
            'appointment_date' => '2020-01-06',
            'start_time' => '09:00',
        ])->json('data.id');

        $swept = $this->withinCompany(fn (): int => app(AppointmentService::class)->markNoShows());

        $this->assertSame(1, $swept);
        $this->authCompany()->getJson("/api/company/appointments/{$id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'no_show');
    }

    private function withinCompany(callable $callback): mixed
    {
        return $this->withinTenant(function () use ($callback): mixed {
            config(['tenant.company_id' => $this->company->id]);

            return $callback();
        });
    }
}
