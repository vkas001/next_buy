<?php

declare(strict_types=1);

namespace Tests\Feature\Logistics;

use Ibiz\Modules\Logistics\Models\LogShipment;
use Ibiz\Modules\Masters\Database\Seeders\NumberingTypeSeeder;
use Tests\TenantTestCase;

/**
 * Logistics vertical — company-tier routes under api/company/logistics/*.
 * Exercises carrier CRUD, the shipment lifecycle (create → dispatch → event →
 * deliver), an illegal transition, and route registration.
 */
class LogisticsModuleApiTest extends TenantTestCase
{
    use InteractsWithLogisticsCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installLogisticsModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
        $this->grantLogisticsPermissions();

        $this->withinCompany(fn () => (new NumberingTypeSeeder)->run());
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    private function createCarrier(): int
    {
        $response = $this->authCompany()->postJson('/api/company/logistics/carriers', [
            'name' => 'Fast Freight',
            'code' => 'FAST',
            'contact' => '9800000000',
        ]);
        $response->assertCreated();

        return (int) $response->json('data.id');
    }

    private function createShipment(?int $carrierId = null): array
    {
        $response = $this->authCompany()->postJson('/api/company/logistics', [
            'carrier_id' => $carrierId,
            'consignee_name' => 'Acme Retail',
            'origin' => 'Kathmandu',
            'destination' => 'Pokhara',
            'freight_minor' => 250000,
        ]);
        $response->assertCreated();

        return [
            'id' => (int) $response->json('data.id'),
            'shipment_no' => (string) $response->json('data.shipment_no'),
        ];
    }

    public function test_carrier_crud_is_functional(): void
    {
        $id = $this->createCarrier();

        $this->authCompany()->getJson('/api/company/logistics/carriers')
            ->assertOk()
            ->assertJsonFragment(['id' => $id]);

        $this->authCompany()->getJson('/api/company/logistics/carriers/'.$id)
            ->assertOk()
            ->assertJsonFragment(['code' => 'FAST']);

        $this->authCompany()->putJson('/api/company/logistics/carriers/'.$id, [
            'name' => 'Fast Freight Ltd',
            'code' => 'FAST',
        ])->assertOk()->assertJsonFragment(['name' => 'Fast Freight Ltd']);

        $this->authCompany()->deleteJson('/api/company/logistics/carriers/'.$id)->assertOk();
    }

    public function test_shipment_lifecycle_dispatches_tracks_and_delivers(): void
    {
        $carrierId = $this->createCarrier();
        ['id' => $id, 'shipment_no' => $shipmentNo] = $this->createShipment($carrierId);

        $this->assertStringStartsWith('SHP', $shipmentNo);

        $this->authCompany()->getJson("/api/company/logistics/{$id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'draft');

        $this->authCompany()->postJson("/api/company/logistics/{$id}/dispatch")
            ->assertOk()
            ->assertJsonPath('data.status', 'dispatched');

        $this->authCompany()->postJson("/api/company/logistics/{$id}/events", [
            'status' => 'in_transit',
            'location' => 'Mugling',
            'remarks' => 'Departed the hub',
        ])->assertOk()->assertJsonPath('data.status', 'in_transit');

        $this->authCompany()->postJson("/api/company/logistics/{$id}/deliver")
            ->assertOk()
            ->assertJsonPath('data.status', 'delivered');

        $this->authCompany()->getJson("/api/company/logistics/{$id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'delivered')
            ->assertJsonCount(1, 'data.events')
            ->assertJsonPath('data.events.0.location', 'Mugling');

        $this->withinCompany(function () use ($id): void {
            $shipment = LogShipment::query()->findOrFail($id);
            $this->assertNotNull($shipment->dispatched_at);
            $this->assertNotNull($shipment->delivered_at);
        });
    }

    public function test_illegal_status_transition_is_rejected(): void
    {
        ['id' => $id] = $this->createShipment();

        // draft → delivered is not a legal move (must dispatch first).
        $this->authCompany()->postJson("/api/company/logistics/{$id}/deliver")
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');

        // A tracking event cannot skip ahead from draft either.
        $this->authCompany()->postJson("/api/company/logistics/{$id}/events", [
            'status' => 'delivered',
        ])->assertStatus(422)->assertJsonValidationErrors('status');

        // Cancel is legal from a non-terminal state.
        $this->authCompany()->postJson("/api/company/logistics/{$id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        // Cancelled is terminal: no further transition.
        $this->authCompany()->postJson("/api/company/logistics/{$id}/dispatch")
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');
    }

    public function test_routes_are_registered_under_the_logistics_prefix(): void
    {
        $response = $this->getJson('/api/company/logistics');

        $this->assertNotEquals(404, $response->getStatusCode());
    }

    private function withinCompany(callable $callback): mixed
    {
        return $this->withinTenant(function () use ($callback): mixed {
            config(['tenant.company_id' => $this->company->id]);

            return $callback();
        });
    }
}
