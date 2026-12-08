<?php

declare(strict_types=1);

namespace Tests\Feature\Kds;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Company-tier KDS API: station CRUD, firing a ticket with lines, the board
 * filters, the forward-only status ladder with display timers, per-line bumping
 * rolling the ticket up to the slowest line, and route/table registration.
 */
class KdsModuleApiTest extends KdsTenantTestCase
{
    use InteractsWithKdsCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installKdsModule();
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
            'kds-stations.index',
            'kds-stations.store',
            'kds-stations.show',
            'kds-stations.update',
            'kds-stations.destroy',
            'kds-tickets.index',
            'kds-tickets.store',
            'kds-tickets.show',
            'kds-tickets.status',
            'kds-tickets.items.status',
        ];

        foreach ($expected as $name) {
            $this->assertTrue(
                Route::getRoutes()->hasNamedRoute($name),
                "Expected route [{$name}] to be registered."
            );
        }

        $store = Route::getRoutes()->getByName('kds-tickets.store');
        $this->assertNotNull($store);
        $this->assertSame('api/company/kds/tickets', $store->uri());
        $this->assertContains('module.enabled:kds', $store->gatherMiddleware());
        $this->assertContains('ensure.token.tenant.matches', $store->gatherMiddleware());
        $this->assertContains('throttle:tenant-api', $store->gatherMiddleware());
        $this->assertContains('permission:kds:manage', $store->gatherMiddleware());

        $index = Route::getRoutes()->getByName('kds-tickets.index');
        $this->assertNotNull($index);
        $this->assertContains('permission:kds:view', $index->gatherMiddleware());

        $connection = Schema::connection('company');
        foreach (['kds_core_marker', 'kds_stations', 'kds_tickets', 'kds_ticket_items'] as $table) {
            $this->assertTrue($connection->hasTable($table), "Expected table [{$table}] to exist.");
        }
    }

    public function test_station_crud(): void
    {
        $create = $this->authCompany()->postJson('/api/company/kds/stations', [
            'name' => 'Hot Kitchen',
            'code' => 'KIT-01',
            'station_type' => 'kitchen',
            'sort_order' => 1,
        ]);

        $create->assertCreated();
        $create->assertJsonPath('data.code', 'KIT-01');
        $create->assertJsonPath('data.station_type', 'kitchen');
        $id = (int) $create->json('data.id');

        $this->authCompany()->getJson('/api/company/kds/stations')
            ->assertOk()
            ->assertJsonPath('data.0.id', $id);

        $this->authCompany()->putJson('/api/company/kds/stations/'.$id, [
            'name' => 'Hot Line',
            'code' => 'KIT-01',
            'station_type' => 'kitchen',
            'sort_order' => 2,
        ])->assertOk()->assertJsonPath('data.name', 'Hot Line');

        $this->authCompany()->getJson('/api/company/kds/stations/'.$id)
            ->assertOk()
            ->assertJsonPath('data.sort_order', 2);

        $this->authCompany()->deleteJson('/api/company/kds/stations/'.$id)
            ->assertOk();

        $this->authCompany()->getJson('/api/company/kds/stations/'.$id)
            ->assertNotFound();
    }

    public function test_fire_ticket_creates_pending_lines_and_the_board_filters(): void
    {
        $kitchen = $this->createStation('Kitchen', 'KIT-1', 'kitchen');
        $bar = $this->createStation('Bar', 'BAR-1', 'bar');

        $fire = $this->authCompany()->postJson('/api/company/kds/tickets', [
            'station_id' => $kitchen,
            'source_type' => 'cafe_order',
            'source_id' => 42,
            'items' => [
                ['name' => 'Momo', 'quantity' => 2],
                ['name' => 'Chowmein', 'quantity' => 1, 'note' => 'no chilli'],
            ],
        ]);

        $fire->assertCreated();
        $fire->assertJsonPath('data.status', 'pending');
        $fire->assertJsonPath('data.station_id', $kitchen);
        $this->assertStringStartsWith('K', (string) $fire->json('data.ticket_no'));
        $this->assertNotNull($fire->json('data.fired_at'));
        $this->assertCount(2, $fire->json('data.items'));
        $this->assertSame('pending', $fire->json('data.items.0.status'));
        $this->assertSame(2, $fire->json('data.items.0.quantity'));

        // A second ticket on another station must not leak into the filter.
        $this->authCompany()->postJson('/api/company/kds/tickets', [
            'station_id' => $bar,
            'items' => [['name' => 'Latte']],
        ])->assertCreated();

        $board = $this->authCompany()->getJson('/api/company/kds/tickets?station_id='.$kitchen);
        $board->assertOk();
        $board->assertJsonCount(1, 'data');
        $board->assertJsonPath('data.0.station_id', $kitchen);

        $bySource = $this->authCompany()->getJson('/api/company/kds/tickets?source_type=cafe_order&source_id=42');
        $bySource->assertOk();
        $bySource->assertJsonCount(1, 'data');
    }

    public function test_ticket_status_transition_sets_timers_and_rejects_backwards(): void
    {
        $station = $this->createStation('Kitchen', 'KIT-1', 'kitchen');

        $ticketId = (int) $this->authCompany()->postJson('/api/company/kds/tickets', [
            'station_id' => $station,
            'items' => [['name' => 'Pizza']],
        ])->json('data.id');

        $this->authCompany()->postJson("/api/company/kds/tickets/{$ticketId}/status", [
            'status' => 'in_progress',
        ])->assertOk()->assertJsonPath('data.status', 'in_progress');

        $ready = $this->authCompany()->postJson("/api/company/kds/tickets/{$ticketId}/status", [
            'status' => 'ready',
        ]);
        $ready->assertOk()->assertJsonPath('data.status', 'ready');
        $this->assertNotNull($ready->json('data.ready_at'));

        $served = $this->authCompany()->postJson("/api/company/kds/tickets/{$ticketId}/status", [
            'status' => 'served',
        ]);
        $served->assertOk()->assertJsonPath('data.status', 'served');
        $this->assertNotNull($served->json('data.served_at'));

        // Backwards is rejected.
        $this->authCompany()->postJson("/api/company/kds/tickets/{$ticketId}/status", [
            'status' => 'pending',
        ])->assertStatus(422)->assertJsonValidationErrors('status');

        // An unknown status is rejected by validation.
        $this->authCompany()->postJson("/api/company/kds/tickets/{$ticketId}/status", [
            'status' => 'burnt',
        ])->assertStatus(422)->assertJsonValidationErrors('status');
    }

    public function test_item_bump_rolls_ticket_up_to_the_slowest_line(): void
    {
        $station = $this->createStation('Kitchen', 'KIT-1', 'kitchen');

        $fire = $this->authCompany()->postJson('/api/company/kds/tickets', [
            'station_id' => $station,
            'items' => [
                ['name' => 'Steak'],
                ['name' => 'Fries'],
            ],
        ]);

        $ticketId = (int) $fire->json('data.id');
        $firstItem = (int) $fire->json('data.items.0.id');
        $secondItem = (int) $fire->json('data.items.1.id');

        // One line ready while the other is pending: the ticket is still pending.
        $this->authCompany()->postJson(
            "/api/company/kds/tickets/{$ticketId}/items/{$firstItem}/status",
            ['status' => 'ready']
        )->assertOk()->assertJsonPath('data.status', 'pending');

        // Every line ready: the ticket becomes ready with a ready_at stamp.
        $rolled = $this->authCompany()->postJson(
            "/api/company/kds/tickets/{$ticketId}/items/{$secondItem}/status",
            ['status' => 'ready']
        );
        $rolled->assertOk()->assertJsonPath('data.status', 'ready');
        $this->assertNotNull($rolled->json('data.ready_at'));

        // A line cannot move backwards.
        $this->authCompany()->postJson(
            "/api/company/kds/tickets/{$ticketId}/items/{$firstItem}/status",
            ['status' => 'pending']
        )->assertStatus(422)->assertJsonValidationErrors('status');
    }

    public function test_firing_to_an_inactive_station_is_rejected(): void
    {
        $station = $this->createStation('Closed Bar', 'BAR-X', 'bar');

        $this->authCompany()->putJson('/api/company/kds/stations/'.$station, [
            'name' => 'Closed Bar',
            'code' => 'BAR-X',
            'station_type' => 'bar',
            'is_active' => false,
        ])->assertOk();

        $this->authCompany()->postJson('/api/company/kds/tickets', [
            'station_id' => $station,
            'items' => [['name' => 'Beer']],
        ])->assertStatus(422)->assertJsonValidationErrors('station_id');
    }

    private function createStation(string $name, string $code, string $type): int
    {
        $response = $this->authCompany()->postJson('/api/company/kds/stations', [
            'name' => $name,
            'code' => $code,
            'station_type' => $type,
        ]);

        $response->assertCreated();

        return (int) $response->json('data.id');
    }
}
