<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TenantTestCase;

/**
 * Inventory price catalog API tests.
 *
 * Exercises the read-only price routes (price-tiers, price-lists, item-prices)
 * registered by the inventory module under api/company/inventory/*. Mirrors the
 * InventoryCatalogApiTest provisioning pattern: a real sqlite company database
 * is migrated (foundation + inventory + tax) and the company context is
 * activated via the X-Company-ID header.
 */
class InventoryPriceApiTest extends TenantTestCase
{
    use RefreshDatabase;

    protected AppModule $module;

    protected function setUp(): void
    {
        parent::setUp();

        $this->module = AppModule::create([
            'key' => 'inventory',
            'module_key' => 'inventory',
            'display_name' => 'Inventory',
            'component_name' => 'TenantInventoryItems',
            'realms' => ['company'],
            'is_system' => true,
            'is_active' => true,
            'bundle_url' => 'modules/inventory/1.0.0/bundle.js',
            'version' => '1.0.0',
            'min_kernel_version' => '2.0.0',
            'min_app_version' => '2.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->module->id,
            'status' => 'enabled',
            'version' => '1.0.0',
            'installed_at' => now(),
        ]);

        $this->withinTenant(function () {
            $this->managementUser->companyAssignments()->create([
                'company_id' => $this->company->id,
                'role_id' => $this->managerRole->id,
            ]);
        });

        $this->provisionCompanyDatabase($this->company->id);
        $this->ensureCompanyUser($this->managementUser->id);
        $this->ensureBranchesTable();
    }

    protected function tearDown(): void
    {
        DB::purge('company');
        config()->offsetUnset('database.connections.company');

        foreach (glob(database_path('ibiz_test_c*')) ?: [] as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    /**
     * Build the company sqlite database using the same minimal, sqlite-compatible
     * migration set as InventoryCatalogApiTest.
     */
    protected function provisionCompanyDatabase(int $companyId): void
    {
        $dbPath = database_path('ibiz_test_c'.$companyId);

        if (! is_file($dbPath)) {
            touch($dbPath);
        }

        config([
            'database.connections.company' => [
                'driver' => 'sqlite',
                'database' => $dbPath,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);

        DB::purge('company');

        $paths = [
            database_path('migrations/tenant/00_foundation'),
            base_path('packages/modules/inventory/database/migrations/company'),
            base_path('packages/modules/masters/database/migrations/company'),
            base_path('packages/modules/tax/database/migrations/company'),
        ];

        Artisan::call('migrate', [
            '--database' => 'company',
            '--path' => $paths,
            '--force' => true,
            '--realpath' => true,
        ]);

        DB::purge('company');
    }

    /**
     * item_prices.created_by_user_id is a required FK to users, which is not part
     * of the test company migration set — create the table + a matching row so
     * price inserts resolve against the same id the web/tenant user uses.
     */
    protected function ensureCompanyUser(int $id): void
    {
        $schema = Schema::connection('company');

        if (! $schema->hasTable('users')) {
            $schema->create('users', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('username')->nullable();
                $table->string('email')->nullable();
                $table->string('password')->nullable();
                $table->timestamps();
            });
        }

        DB::connection('company')->table('users')->updateOrInsert(
            ['id' => $id],
            ['name' => 'Price Test User', 'created_at' => now(), 'updated_at' => now()]
        );
    }

    /**
     * stock_masters holds a nullable FK to branches, which is not part of the
     * test company migration set — create a minimal table so inserts resolve.
     */
    protected function ensureBranchesTable(): void
    {
        $schema = Schema::connection('company');

        if ($schema->hasTable('branches')) {
            return;
        }

        $schema->create('branches', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    protected function authCompany(): static
    {
        return $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->company->id);
    }

    protected function companyTable(string $table)
    {
        return DB::connection('company')->table($table);
    }

    protected function insertTier(string $name, string $code, int $priority, bool $isActive = true): int
    {
        return (int) $this->companyTable('price_tiers')->insertGetId([
            'name' => $name,
            'code' => $code,
            'description' => null,
            'priority' => $priority,
            'is_active' => $isActive,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function insertItemViaApi(): int
    {
        $this->withinTenant(function () {
            $this->companyTable('item_types')->insert([
                'name' => 'Simple',
                'slug' => 'simple',
                'code' => 'SIMPLE',
                'track_inventory' => true,
                'is_physical' => true,
                'pricing_type' => 'simple',
                'is_active' => true,
                'sort_order' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $typeId = (int) $this->companyTable('item_types')->first()->id;

        $create = $this->authCompany()->postJson('/api/company/inventory/items', [
            'name' => 'Price Widget',
            'code' => 'PRI-001',
            'item_type_id' => $typeId,
            'track_inventory' => true,
            'is_active' => true,
        ]);

        $create->assertCreated();

        return (int) $create->json('data.id');
    }

    protected function insertItemPrice(array $overrides): int
    {
        $row = array_merge([
            'item_id' => 1,
            'price_tier_id' => 1,
            'price_list_id' => null,
            'purchase_price' => 0,
            'sale_price' => 0,
            'mrp' => 0,
            'min_sale_price' => 0,
            'max_discount_percent' => 0,
            'max_discount_amount' => 0,
            'min_quantity' => 1,
            'max_quantity' => null,
            'is_tax_inclusive' => false,
            'valid_from' => null,
            'valid_to' => null,
            'priority' => 0,
            'is_active' => true,
            'created_by_user_id' => $this->managementUser->id,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides);

        return (int) $this->companyTable('item_prices')->insertGetId($row);
    }

    public function test_price_tiers_index_returns_seeded_tiers(): void
    {
        $this->insertTier('Wholesale', 'WHOLESALE', 20);
        $this->insertTier('Retail', 'RETAIL', 10);

        $response = $this->authCompany()->getJson('/api/company/inventory/price-tiers');

        $response->assertOk();
        $response->assertJsonCount(2, 'data');
        $codes = collect($response->json('data'))->pluck('code')->all();
        $this->assertContains('RETAIL', $codes);
        $this->assertContains('WHOLESALE', $codes);
        $response->assertJsonPath('data.0.priority', 20);
        $response->assertJsonPath('data.0.is_active', true);
    }

    public function test_price_lists_index_filters_by_price_tier(): void
    {
        $retailTier = $this->insertTier('Retail', 'RETAIL', 10);
        $wholesaleTier = $this->insertTier('Wholesale', 'WHOLESALE', 20);

        $this->companyTable('price_lists')->insert([
            'price_tier_id' => $retailTier,
            'name' => 'Store Front',
            'code' => 'STORE',
            'is_default' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->companyTable('price_lists')->insert([
            'price_tier_id' => $wholesaleTier,
            'name' => 'B2B',
            'code' => 'B2B',
            'is_default' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->authCompany()->getJson('/api/company/inventory/price-lists?price_tier_id='.$retailTier);

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.code', 'STORE');
        $response->assertJsonPath('data.0.price_tier.code', 'RETAIL');
        $response->assertJsonPath('data.0.is_default', true);
    }

    public function test_item_prices_index_filters_by_item_and_valid_window(): void
    {
        $itemId = $this->insertItemViaApi();
        $tierId = $this->insertTier('Retail', 'RETAIL', 10);

        $this->insertItemPrice([
            'item_id' => $itemId,
            'price_tier_id' => $tierId,
            'sale_price' => 120000, // Rs 1,200 — paisa
            'mrp' => 150000,
            'priority' => 5,
            'is_active' => true,
            'valid_to' => now()->addDays(30)->toDateString(),
        ]);
        $this->insertItemPrice([
            'item_id' => $itemId,
            'price_tier_id' => $tierId,
            'sale_price' => 90000,
            'priority' => 5,
            'is_active' => true,
            'valid_to' => now()->subDay()->toDateString(), // expired
        ]);
        $this->insertItemPrice([
            'item_id' => $itemId,
            'price_tier_id' => $tierId,
            'sale_price' => 80000,
            'priority' => 5,
            'is_active' => false, // disabled
        ]);

        $response = $this->authCompany()->getJson('/api/company/inventory/item-prices?item_id='.$itemId.'&valid_now=1');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.sale_price', 120000);
        $response->assertJsonPath('data.0.mrp', 150000);
        $response->assertJsonPath('data.0.is_tax_inclusive', false);
        $response->assertJsonPath('data.0.price_tier.code', 'RETAIL');
        $response->assertJsonPath('data.0.item.code', 'PRI-001');
    }

    public function test_item_prices_unfiltered_returns_all_rows(): void
    {
        $itemId = $this->insertItemViaApi();
        $tierId = $this->insertTier('Retail', 'RETAIL', 10);

        $this->insertItemPrice(['item_id' => $itemId, 'price_tier_id' => $tierId, 'sale_price' => 5000]);
        $this->insertItemPrice(['item_id' => $itemId, 'price_tier_id' => $tierId, 'sale_price' => 6000, 'priority' => 10]);

        $response = $this->authCompany()->getJson('/api/company/inventory/item-prices?item_id='.$itemId);

        $response->assertOk();
        $response->assertJsonCount(2, 'data');
        $response->assertJsonPath('data.0.sale_price', 6000);
        $response->assertJsonPath('data.1.sale_price', 5000);
    }

    public function test_stock_masters_index_filters_by_item_id(): void
    {
        $itemId = $this->insertItemViaApi();

        $unitId = (int) $this->companyTable('item_units')->insertGetId([
            'item_id' => $itemId,
            'name' => 'Piece',
            'short_name' => 'pcs',
            'conversion_factor' => 1,
            'is_main' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->companyTable('stock_masters')->insert([
            'branch_id' => null,
            'item_id' => $itemId,
            'item_unit_id' => $unitId,
            'current_quantity' => 25,
            'available_quantity' => 25,
            'reorder_level' => 10,
            'stock_status' => 'healthy',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->authCompany()->getJson('/api/company/inventory/stock-masters?item_id='.$itemId);

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.item_id', $itemId);
        $response->assertJsonPath('data.0.available_quantity', '25.000');
        $response->assertJsonPath('data.0.item.code', 'PRI-001');
    }

    /**
     * Regression: model-based exists rules must resolve tier/list lookups on
     * the company connection. String rules ('exists:price_tiers,id') run on
     * the tenant DB and 500 with SQLSTATE 42S02 instead.
     */
    public function test_item_price_store_validates_tier_on_company_connection(): void
    {
        $itemId = $this->insertItemViaApi();
        $tierId = $this->insertTier('Retail', 'RETAIL', 10);

        $response = $this->authCompany()->postJson('/api/company/inventory/item-prices', [
            'item_id' => $itemId,
            'price_tier_id' => $tierId,
            'sale_price' => 120000,
            'is_active' => true,
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.price_tier_id', $tierId);
    }

    public function test_price_list_store_validates_tier_on_company_connection(): void
    {
        $tierId = $this->insertTier('Retail', 'RETAIL', 10);

        $response = $this->authCompany()->postJson('/api/company/inventory/price-lists', [
            'price_tier_id' => $tierId,
            'name' => 'Store Front',
            'code' => 'STORE',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.price_tier_id', $tierId);
    }
}
