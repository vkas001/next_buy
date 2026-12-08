<?php

declare(strict_types=1);

namespace Tests\Feature\Resources;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

/**
 * Company-tier resources API: configurable resource types, the hierarchical
 * assignable units (room→bed / ward→bed) and time-boxed allocations with the
 * capacity + double-booking guards.
 */
class ResourcesModuleApiTest extends ResourcesTenantTestCase
{
    use InteractsWithResourcesCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installResourcesModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_routes_are_registered_under_the_module_prefix_and_tables_exist(): void
    {
        $expected = [
            'resource-types.index',
            'resource-types.store',
            'resource-types.show',
            'resource-types.update',
            'resource-types.destroy',
            'resources.index',
            'resources.store',
            'resources.show',
            'resources.update',
            'resources.destroy',
            'resource-allocations.index',
            'resource-allocations.store',
            'resource-allocations.show',
            'resource-allocations.release',
        ];

        foreach ($expected as $name) {
            $this->assertTrue(
                Route::getRoutes()->hasNamedRoute($name),
                "Expected route [{$name}] to be registered."
            );
        }

        $store = Route::getRoutes()->getByName('resources.store');
        $this->assertNotNull($store);
        $this->assertSame('api/company/resources/resources', $store->uri());
        $this->assertContains('module.enabled:resources', $store->gatherMiddleware());
        $this->assertContains('ensure.token.tenant.matches', $store->gatherMiddleware());
        $this->assertContains('throttle:tenant-api', $store->gatherMiddleware());
        $this->assertContains('permission:resource:manage', $store->gatherMiddleware());

        $connection = Schema::connection('company');
        foreach (['resource_core_marker', 'resource_types', 'resources', 'resource_allocations'] as $table) {
            $this->assertTrue($connection->hasTable($table), "Expected table [{$table}] to exist.");
        }
    }

    public function test_resource_type_and_hierarchical_resource_crud(): void
    {
        $roomTypeId = $this->createType('room', 'Room');
        $bedTypeId = $this->createType('bed', 'Bed');

        $room = $this->authCompany()->postJson('/api/company/resources/resources', [
            'resource_type_id' => $roomTypeId,
            'code' => 'R-101',
            'name' => 'Room 101',
            'capacity' => 1,
        ]);
        $room->assertCreated();
        $room->assertJsonPath('data.status', 'free');
        $roomId = (int) $room->json('data.id');

        $bed = $this->authCompany()->postJson('/api/company/resources/resources', [
            'resource_type_id' => $bedTypeId,
            'parent_id' => $roomId,
            'code' => 'R-101-B1',
            'name' => 'Bed 1',
        ]);
        $bed->assertCreated();
        $bed->assertJsonPath('data.parent_id', $roomId);
        $bed->assertJsonPath('data.capacity', 1);

        $this->authCompany()->getJson('/api/company/resources/resources?parent_id='.$roomId)
            ->assertOk()
            ->assertJsonPath('data.0.code', 'R-101-B1');

        $this->authCompany()->getJson('/api/company/resources/resources/'.$roomId)
            ->assertOk()
            ->assertJsonPath('data.type_code', 'room');

        $this->authCompany()->putJson('/api/company/resources/resources/'.$roomId, [
            'resource_type_id' => $roomTypeId,
            'code' => 'R-101',
            'name' => 'Room 101 (renamed)',
            'capacity' => 2,
        ])->assertOk()->assertJsonPath('data.capacity', 2);

        // A resource type referenced by a resource cannot be deleted.
        $this->authCompany()->deleteJson('/api/company/resources/resource-types/'.$roomTypeId)
            ->assertStatus(422);
    }

    public function test_resource_validation_rejects_bad_capacity_status_and_self_parent(): void
    {
        $typeId = $this->createType('room', 'Room');

        $this->authCompany()->postJson('/api/company/resources/resources', [
            'resource_type_id' => $typeId,
            'code' => 'BAD-1',
            'name' => 'Bad capacity',
            'capacity' => 0,
        ])->assertStatus(422)->assertJsonValidationErrors('capacity');

        $this->authCompany()->postJson('/api/company/resources/resources', [
            'resource_type_id' => $typeId,
            'code' => 'BAD-2',
            'name' => 'Bad status',
            'capacity' => 1,
            'status' => 'nonsense',
        ])->assertStatus(422)->assertJsonValidationErrors('status');

        $roomId = $this->createResource($typeId, 'SELF-1', 'Self parent');

        $this->authCompany()->putJson('/api/company/resources/resources/'.$roomId, [
            'resource_type_id' => $typeId,
            'code' => 'SELF-1',
            'name' => 'Self parent',
            'capacity' => 1,
            'parent_id' => $roomId,
        ])->assertStatus(422)->assertJsonValidationErrors('parent_id');
    }

    public function test_allocation_rejects_double_booking_for_capacity_one(): void
    {
        $typeId = $this->createType('room', 'Room');
        $roomId = $this->createResource($typeId, 'DB-101', 'Double book room');

        $this->allocate($roomId, '2026-11-01 10:00:00', '2026-11-01 12:00:00')
            ->assertCreated()
            ->assertJsonPath('data.status', 'active');

        // Overlapping period is refused (capacity 1, one active booking).
        $this->allocate($roomId, '2026-11-01 10:30:00', '2026-11-01 11:30:00')
            ->assertStatus(422)
            ->assertJsonValidationErrors('resource_id');

        // An adjacent (non-overlapping) period is allowed.
        $this->allocate($roomId, '2026-11-01 12:00:00', '2026-11-01 14:00:00')
            ->assertCreated();
    }

    public function test_allocation_respects_capacity_greater_than_one(): void
    {
        $typeId = $this->createType('table', 'Table');
        $tableId = $this->createResource($typeId, 'T-1', 'Shared table', 2);

        $this->allocate($tableId, '2026-11-02 18:00:00', '2026-11-02 20:00:00')->assertCreated();
        $this->allocate($tableId, '2026-11-02 18:30:00', '2026-11-02 19:30:00')->assertCreated();

        // A third overlapping booking exceeds capacity.
        $this->allocate($tableId, '2026-11-02 19:00:00', '2026-11-02 21:00:00')
            ->assertStatus(422)
            ->assertJsonValidationErrors('resource_id');
    }

    public function test_release_frees_the_slot_and_is_idempotent(): void
    {
        $typeId = $this->createType('bed', 'Bed');
        $bedId = $this->createResource($typeId, 'B-9', 'Release bed');

        $allocationId = (int) $this->allocate($bedId, '2026-11-03 08:00:00', '2026-11-03 10:00:00')
            ->assertCreated()
            ->json('data.id');

        $this->authCompany()->postJson("/api/company/resources/allocations/{$allocationId}/release")
            ->assertOk()
            ->assertJsonPath('data.status', 'released');

        // Releasing again is idempotent.
        $this->authCompany()->postJson("/api/company/resources/allocations/{$allocationId}/release")
            ->assertOk()
            ->assertJsonPath('data.status', 'released');

        // The slot is free again for an overlapping booking.
        $this->allocate($bedId, '2026-11-03 09:00:00', '2026-11-03 11:00:00')->assertCreated();
    }

    public function test_allocation_rejects_inverted_period_and_maintenance_resource(): void
    {
        $typeId = $this->createType('station', 'Station');
        $stationId = $this->createResource($typeId, 'ST-1', 'Station');

        $this->allocate($stationId, '2026-11-04 12:00:00', '2026-11-04 10:00:00')
            ->assertStatus(422)
            ->assertJsonValidationErrors('released_on');

        $this->authCompany()->putJson('/api/company/resources/resources/'.$stationId, [
            'resource_type_id' => $typeId,
            'code' => 'ST-1',
            'name' => 'Station',
            'capacity' => 1,
            'status' => 'maintenance',
        ])->assertOk()->assertJsonPath('data.status', 'maintenance');

        $this->allocate($stationId, '2026-11-04 10:00:00', '2026-11-04 11:00:00')
            ->assertStatus(422)
            ->assertJsonValidationErrors('resource_id');
    }

    private function createType(string $code, string $name): int
    {
        $response = $this->authCompany()->postJson('/api/company/resources/resource-types', [
            'code' => $code,
            'name' => $name,
        ]);

        $response->assertCreated();

        return (int) $response->json('data.id');
    }

    private function createResource(int $typeId, string $code, string $name, int $capacity = 1): int
    {
        $response = $this->authCompany()->postJson('/api/company/resources/resources', [
            'resource_type_id' => $typeId,
            'code' => $code,
            'name' => $name,
            'capacity' => $capacity,
        ]);

        $response->assertCreated();

        return (int) $response->json('data.id');
    }

    private function allocate(int $resourceId, string $allocatedOn, string $releasedOn): TestResponse
    {
        return $this->authCompany()->postJson('/api/company/resources/allocations', [
            'resource_id' => $resourceId,
            'subject_type' => 'guest',
            'subject_id' => 'G-1',
            'allocated_on' => $allocatedOn,
            'released_on' => $releasedOn,
        ]);
    }
}
