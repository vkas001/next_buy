<?php

declare(strict_types=1);

namespace Tests\Feature\Warehouse;

use Ibiz\Modules\Inventory\Services\StockReservationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Company-tier warehouse API: hierarchical locations, directed putaway, wave
 * picking over reservations, cross-docking, ABC cycle counting (including blind
 * counts) and the shrinkage reason taxonomy.
 */
class WarehouseModuleApiTest extends WarehouseTenantTestCase
{
    use InteractsWithWarehouseCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installWarehouseModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
        $this->seedWarehouseFixtures();
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_routes_are_registered_under_the_module_prefix_and_tables_exist(): void
    {
        $expected = [
            'wh-locations.index',
            'wh-locations.store',
            'wh-putaway-rules.index',
            'wh-putaway-rules.resolve',
            'wh-waves.index',
            'wh-waves.store',
            'wh-waves.release',
            'wh-waves.complete',
            'wh-pick-tasks.pick',
            'wh-cross-dock-records.index',
            'wh-cross-dock-records.complete',
            'wh-shrinkage-reasons.index',
            'wh-stock-counts.index',
            'wh-stock-counts.lines.store',
            'wh-stock-counts.approve',
            'wh-abc-classification.index',
        ];

        foreach ($expected as $name) {
            $this->assertTrue(
                Route::getRoutes()->hasNamedRoute($name),
                "Expected route [{$name}] to be registered."
            );
        }

        $store = Route::getRoutes()->getByName('wh-locations.store');
        $this->assertNotNull($store);
        $this->assertSame('api/company/warehouse/locations', $store->uri());
        $this->assertContains('module.enabled:warehouse', $store->gatherMiddleware());
        $this->assertContains('ensure.token.tenant.matches', $store->gatherMiddleware());
        $this->assertContains('throttle:tenant-api', $store->gatherMiddleware());
        $this->assertContains('permission:wh_location:create', $store->gatherMiddleware());

        $connection = Schema::connection('company');
        foreach (['wh_core_marker', 'wh_locations', 'wh_putaway_rules', 'wh_pick_waves', 'wh_pick_tasks', 'wh_cross_dock_records', 'wh_shrinkage_reasons', 'wh_stock_counts', 'wh_stock_count_lines'] as $table) {
            $this->assertTrue($connection->hasTable($table), "Expected table [{$table}] to exist.");
        }

        $this->assertTrue($connection->hasColumn('stock_masters', 'location_id'));
        $this->assertTrue($connection->hasColumn('stock_transactions', 'location_id'));
    }

    public function test_location_hierarchy_crud(): void
    {
        $warehouse = $this->authCompany()->postJson('/api/company/warehouse/locations', [
            'type' => 'warehouse',
            'code' => 'WH-1',
            'name' => 'Main Warehouse',
            'branch_id' => $this->fixtures['branch_id'],
        ]);

        $warehouse->assertCreated();
        $warehouse->assertJsonPath('data.type', 'warehouse');
        $warehouseId = (int) $warehouse->json('data.id');

        $bin = $this->authCompany()->postJson('/api/company/warehouse/locations', [
            'type' => 'bin',
            'code' => 'WH-1-B-01',
            'name' => 'Bin 01',
            'parent_id' => $warehouseId,
        ]);

        $bin->assertCreated();
        $bin->assertJsonPath('data.parent_id', $warehouseId);

        $this->authCompany()->getJson('/api/company/warehouse/locations?parent_id='.$warehouseId)
            ->assertOk()
            ->assertJsonPath('data.0.code', 'WH-1-B-01');
    }

    public function test_directed_putaway_resolves_the_target_location(): void
    {
        $binId = $this->createLocation('bin', 'PUT-BIN-1', 'Putaway Bin');

        $this->authCompany()->postJson('/api/company/warehouse/putaway-rules', [
            'name' => 'Widgets to bin 1',
            'item_id' => $this->fixtures['item_id'],
            'to_location_id' => $binId,
            'strategy' => 'directed',
            'priority' => 1,
        ])->assertCreated();

        $this->authCompany()->postJson('/api/company/warehouse/putaway-rules/resolve', [
            'item_id' => $this->fixtures['item_id'],
            'branch_id' => $this->fixtures['branch_id'],
        ])
            ->assertOk()
            ->assertJsonPath('data.id', $binId);
    }

    public function test_wave_picking_lifecycle_over_reservations(): void
    {
        $this->seedStock($this->fixtures['item_id'], $this->fixtures['item_unit_id'], 100);

        $this->withinCompanyContext(function (): void {
            app(StockReservationService::class)->reserve(
                [[
                    'item_id' => $this->fixtures['item_id'],
                    'item_unit_id' => $this->fixtures['item_unit_id'],
                    'quantity' => 30,
                ]],
                'test_order',
                7,
                $this->fixtures['branch_id'],
                (int) $this->managementUser->id,
            );
        });

        $create = $this->authCompany()->postJson('/api/company/warehouse/waves', [
            'branch_id' => $this->fixtures['branch_id'],
            'strategy' => 'batch',
            'reference_type' => 'test_order',
            'reference_id' => 7,
        ]);

        $create->assertCreated();
        $create->assertJsonPath('data.status', 'draft');
        $create->assertJsonPath('data.tasks.0.quantity', 30);
        $waveId = (int) $create->json('data.id');
        $taskId = (int) $create->json('data.tasks.0.id');

        $this->authCompany()->postJson("/api/company/warehouse/waves/{$waveId}/release")
            ->assertOk()
            ->assertJsonPath('data.status', 'released');

        $this->authCompany()->postJson("/api/company/warehouse/pick-tasks/{$taskId}/pick", [
            'picked_quantity' => 30,
        ])->assertOk()->assertJsonPath('data.status', 'picked');

        $this->authCompany()->postJson("/api/company/warehouse/waves/{$waveId}/complete")
            ->assertOk()
            ->assertJsonPath('data.status', 'picked');
    }

    public function test_cross_dock_record_lifecycle(): void
    {
        $create = $this->authCompany()->postJson('/api/company/warehouse/cross-dock-records', [
            'branch_id' => $this->fixtures['branch_id'],
            'item_id' => $this->fixtures['item_id'],
            'item_unit_id' => $this->fixtures['item_unit_id'],
            'quantity' => 5,
            'outbound_reference_type' => 'sales_order',
            'outbound_reference_id' => 3,
        ]);

        $create->assertCreated();
        $create->assertJsonPath('data.status', 'pending');
        $id = (int) $create->json('data.id');

        $this->authCompany()->postJson("/api/company/warehouse/cross-dock-records/{$id}/complete")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');
    }

    public function test_cycle_count_approval_posts_adjustment_movement(): void
    {
        $this->seedStock($this->fixtures['item_id'], $this->fixtures['item_unit_id'], 100);

        $create = $this->authCompany()->postJson('/api/company/warehouse/stock-counts', [
            'branch_id' => $this->fixtures['branch_id'],
            'blind' => false,
            'items' => [[
                'item_id' => $this->fixtures['item_id'],
                'item_unit_id' => $this->fixtures['item_unit_id'],
            ]],
        ]);

        $create->assertCreated();
        $create->assertJsonPath('data.lines.0.expected_quantity', 100);
        $countId = (int) $create->json('data.id');

        $line = $this->authCompany()->postJson("/api/company/warehouse/stock-counts/{$countId}/lines", [
            'item_id' => $this->fixtures['item_id'],
            'item_unit_id' => $this->fixtures['item_unit_id'],
            'counted_quantity' => 90,
        ]);

        $line->assertCreated();
        $line->assertJsonPath('data.variance_quantity', -10);

        $this->authCompany()->postJson("/api/company/warehouse/stock-counts/{$countId}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->assertSame(90.0, $this->stockQuantity($this->fixtures['item_id'], $this->fixtures['item_unit_id']));

        $movements = DB::connection('company')->table('stock_transactions')
            ->where('reference_type', 'wh_stock_count')
            ->where('quantity_out', '>', 0)
            ->count();

        $this->assertSame(1, $movements, 'Approval must post one outbound adjustment movement.');
    }

    public function test_blind_count_hides_expected_until_approved(): void
    {
        $this->seedStock($this->fixtures['item_id'], $this->fixtures['item_unit_id'], 100);

        $create = $this->authCompany()->postJson('/api/company/warehouse/stock-counts', [
            'branch_id' => $this->fixtures['branch_id'],
            'blind' => true,
            'items' => [[
                'item_id' => $this->fixtures['item_id'],
                'item_unit_id' => $this->fixtures['item_unit_id'],
            ]],
        ]);

        $create->assertCreated();
        $create->assertJsonPath('data.blind', true);
        $create->assertJsonPath('data.lines.0.expected_quantity', null);
        $countId = (int) $create->json('data.id');

        $line = $this->authCompany()->postJson("/api/company/warehouse/stock-counts/{$countId}/lines", [
            'item_id' => $this->fixtures['item_id'],
            'item_unit_id' => $this->fixtures['item_unit_id'],
            'counted_quantity' => 95,
        ]);

        $line->assertCreated();
        $line->assertJsonPath('data.expected_quantity', null);
        $line->assertJsonPath('data.variance_quantity', null);

        $this->authCompany()->postJson("/api/company/warehouse/stock-counts/{$countId}/approve")
            ->assertOk();

        $this->authCompany()->getJson("/api/company/warehouse/stock-counts/{$countId}")
            ->assertOk()
            ->assertJsonPath('data.lines.0.expected_quantity', 100)
            ->assertJsonPath('data.lines.0.variance_quantity', -5);
    }

    public function test_abc_classification_buckets_by_value(): void
    {
        $this->seedStock($this->fixtures['item_id'], $this->fixtures['item_unit_id'], 100, 100);
        $this->seedStock($this->fixtures['second_item_id'], $this->fixtures['second_item_unit_id'], 5, 100);

        $response = $this->authCompany()->getJson('/api/company/warehouse/abc-classification?branch_id='.$this->fixtures['branch_id']);

        $response->assertOk();
        $this->assertSame($this->fixtures['item_id'], $response->json('data.0.item_id'));
        $this->assertSame('A', $response->json('data.0.abc_class'));
        $this->assertSame($this->fixtures['second_item_id'], $response->json('data.1.item_id'));
        $this->assertSame('C', $response->json('data.1.abc_class'));
    }

    public function test_shrinkage_reason_crud(): void
    {
        $create = $this->authCompany()->postJson('/api/company/warehouse/shrinkage-reasons', [
            'code' => 'DAMAGE',
            'name' => 'Damaged goods',
            'category' => 'damage',
        ]);

        $create->assertCreated();
        $create->assertJsonPath('data.category', 'damage');
        $id = (int) $create->json('data.id');

        $this->authCompany()->putJson("/api/company/warehouse/shrinkage-reasons/{$id}", [
            'code' => 'DAMAGE',
            'name' => 'Damaged / broken',
            'category' => 'damage',
        ])->assertOk()->assertJsonPath('data.name', 'Damaged / broken');

        $this->authCompany()->deleteJson("/api/company/warehouse/shrinkage-reasons/{$id}")
            ->assertOk();

        $this->authCompany()->getJson("/api/company/warehouse/shrinkage-reasons/{$id}")
            ->assertNotFound();
    }

    private function createLocation(string $type, string $code, string $name): int
    {
        $response = $this->authCompany()->postJson('/api/company/warehouse/locations', [
            'type' => $type,
            'code' => $code,
            'name' => $name,
        ]);

        $response->assertCreated();

        return (int) $response->json('data.id');
    }
}
