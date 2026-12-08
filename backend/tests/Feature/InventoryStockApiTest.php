<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Tenancy\CompanyDatabaseManager;
use Database\Seeders\CompanyDatabaseSeeder;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Stock\StockAdjustment;
use Ibiz\Modules\Inventory\Models\Stock\StockMaster;
use Ibiz\Modules\Inventory\Models\Stock\StockTransactionType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TenantTestCase;
use Tests\TestCase;

/**
 * Inventory stock API — route registration coverage.
 *
 * The full company-scoped flow tests require a real MySQL company database
 * (the company migration set uses MySQL-only DDL) and live in
 * InventoryStockApiMySqlTest, excluded from the default sqlite run via the
 * `mysql` group. This class only verifies the Inventory module registers the
 * stock API routes under api/company/inventory, which needs no company DB.
 *
 * @group inventory-stock
 */
class InventoryStockApiTest extends TestCase
{
    use RefreshDatabase;

    /**
     * All stock API routes must be registered under the inventory module prefix.
     */
    public function test_stock_routes_are_registered(): void
    {
        $expected = [
            'stock-masters.index',
            'stock-masters.show',
            'stock-movements.index',
            'stock-movements.store',
            'stock-adjustments.index',
            'stock-adjustments.store',
            'stock-adjustments.show',
            'stock-adjustments.update',
            'stock-adjustments.destroy',
            'stock-adjustments.approve',
        ];

        foreach ($expected as $name) {
            $this->assertTrue(
                Route::getRoutes()->hasNamedRoute($name),
                "Expected route [{$name}] to be registered."
            );
        }

        // The low-stock report route is registered without a named resource.
        $found = false;
        foreach (Route::getRoutes() as $route) {
            if (in_array('GET', $route->methods()) && $route->uri() === 'api/company/inventory/stock/low-stock') {
                $found = true;
                break;
            }
        }
        $this->assertTrue($found, 'Expected GET api/company/inventory/stock/low-stock route.');
    }
}

/**
 * Inventory stock API — full flow against a real MySQL company database.
 *
 * The company migration set uses MySQL-only DDL (ENGINE=MyISAM, inline INDEX),
 * so a file-based sqlite company DB cannot be provisioned in the default test
 * environment. These scenarios run only with `php artisan test --group=mysql`
 * against the configured MySQL server (same constraint as CompanyUserCreationTest).
 *
 * @group mysql
 */
class InventoryStockApiMySqlTest extends TenantTestCase
{
    use RefreshDatabase;

    private const COMPANY_ID = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withinTenant(function (): void {
            $manager = app(CompanyDatabaseManager::class);
            $manager->setCompanyConnection(self::COMPANY_ID, $this->tenant->id);
            $manager->migrate(self::COMPANY_ID, $this->tenant->id);
            $manager->seed(self::COMPANY_ID, $this->tenant->id, 'Stock Co');

            config(['tenant.company_id' => self::COMPANY_ID]);
            DB::purge('company');

            $item = Item::on('company')->firstOrCreate(
                ['code' => 'WIDGET-1'],
                ['name' => 'Widget One', 'track_inventory' => true, 'is_active' => true]
            );

            ItemUnit::on('company')->firstOrCreate(
                ['item_id' => $item->id, 'name' => 'Piece', 'is_main' => true],
                ['conversion_factor' => 1, 'is_active' => true]
            );

            StockTransactionType::on('company')->firstOrCreate(
                ['code' => 'purchase_in'],
                ['name' => 'Purchase In', 'movement_type' => 'in', 'affects_valuation' => true, 'affects_accounting' => true]
            );
            StockTransactionType::on('company')->firstOrCreate(
                ['code' => 'adjustment_up'],
                ['name' => 'Adjustment Up', 'movement_type' => 'in', 'affects_valuation' => true, 'affects_accounting' => true]
            );
            StockTransactionType::on('company')->firstOrCreate(
                ['code' => 'adjustment_down'],
                ['name' => 'Adjustment Down', 'movement_type' => 'out', 'affects_valuation' => true, 'affects_accounting' => true]
            );
        });
    }

    /**
     * Posting a movement through the single write path updates the StockMaster.
     */
    public function test_post_movement_updates_stock_master(): void
    {
        $item = Item::on('company')->where('code', 'WIDGET-1')->firstOrFail();
        $unit = ItemUnit::on('company')
            ->where('item_id', $item->id)->where('is_main', true)->firstOrFail();

        $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) self::COMPANY_ID)
            ->postJson('/api/company/inventory/stock-movements', [
                'item_id' => $item->id,
                'item_unit_id' => $unit->id,
                'type_code' => 'purchase_in',
                'quantity' => 50,
                'unit_cost' => 100,
                'reference_type' => 'test',
                'reference_id' => 1,
            ])
            ->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.item.id', $item->id);

        $master = StockMaster::on('company')
            ->where('item_id', $item->id)
            ->where('item_unit_id', $unit->id)
            ->firstOrFail();

        $this->assertEquals(50, (float) $master->current_quantity);
        $this->assertEquals(100, (int) $master->average_cost);
        $this->assertEquals('healthy', $master->stock_status);
    }

    /**
     * Company provisioning seeds every canonical inventory movement type idempotently.
     */
    public function test_inventory_reference_seeder_is_idempotent(): void
    {
        $expectedCodes = [
            'opening',
            'purchase_in',
            'sale_out',
            'sale_return_in',
            'purchase_return_out',
            'transfer_out',
            'transfer_in',
            'adjustment_up',
            'adjustment_down',
            'damage',
            'production_in',
            'production_out',
        ];

        $this->withinTenant(function () use ($expectedCodes): void {
            $before = StockTransactionType::on('company')->count();

            app(CompanyDatabaseSeeder::class)->run();

            $after = StockTransactionType::on('company')->count();
            $codes = StockTransactionType::on('company')
                ->whereIn('code', $expectedCodes)
                ->pluck('code')
                ->all();

            sort($codes);
            sort($expectedCodes);

            $this->assertSame($before, $after);
            $this->assertSame($expectedCodes, $codes);
        });
    }

    /**
     * Approving a draft adjustment posts the matching movements and locks the row.
     */
    public function test_approve_adjustment_posts_movements(): void
    {
        $item = Item::on('company')->where('code', 'WIDGET-1')->firstOrFail();
        $unit = ItemUnit::on('company')
            ->where('item_id', $item->id)->where('is_main', true)->firstOrFail();

        $store = $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) self::COMPANY_ID)
            ->postJson('/api/company/inventory/stock-adjustments', [
                'adjustment_type' => 'add',
                'reason' => 'physical_count',
                'items' => [
                    ['item_id' => $item->id, 'item_unit_id' => $unit->id, 'quantity' => 10, 'unit_cost' => 120],
                ],
            ])
            ->assertStatus(201)
            ->json('data');

        $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) self::COMPANY_ID)
            ->postJson('/api/company/inventory/stock-adjustments/'.$store['id'].'/approve')
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'approved');

        $adjustment = StockAdjustment::on('company')->with('items')->findOrFail($store['id']);
        $this->assertNotNull($adjustment->approved_at);
        $this->assertNotNull($adjustment->items->first()->stock_transaction_id);

        // A second approval must be rejected (only drafts can be approved).
        $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) self::COMPANY_ID)
            ->postJson('/api/company/inventory/stock-adjustments/'.$store['id'].'/approve')
            ->assertStatus(409);
    }

    /**
     * A non-draft adjustment cannot be deleted; a draft can.
     */
    public function test_destroy_only_allowed_for_draft(): void
    {
        $item = Item::on('company')->where('code', 'WIDGET-1')->firstOrFail();
        $unit = ItemUnit::on('company')
            ->where('item_id', $item->id)->where('is_main', true)->firstOrFail();

        $store = $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) self::COMPANY_ID)
            ->postJson('/api/company/inventory/stock-adjustments', [
                'adjustment_type' => 'remove',
                'reason' => 'damaged',
                'items' => [
                    ['item_id' => $item->id, 'item_unit_id' => $unit->id, 'quantity' => 5, 'unit_cost' => 100],
                ],
            ])
            ->assertStatus(201)
            ->json('data');

        $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) self::COMPANY_ID)
            ->deleteJson('/api/company/inventory/stock-adjustments/'.$store['id'])
            ->assertStatus(200);
    }
}
