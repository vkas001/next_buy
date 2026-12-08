<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * Inventory catalog CRUD API tests.
 *
 * Exercises the company-tier routes registered by the inventory module under
 * api/company/inventory/*. The test provisions a real sqlite company database
 * (mirroring CompanyDatabaseManager::provision) and activates a company context
 * via the X-Company-ID header so CompanyScoped models resolve to the right DB.
 */
class InventoryCatalogApiTest extends TenantTestCase
{
    use RefreshDatabase;

    protected AppModule $module;

    protected function setUp(): void
    {
        parent::setUp();

        // Register the inventory module as installed + enabled for the test
        // tenant so the module.enabled:inventory gate passes.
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

        // Assign the management user to the test company so the
        // ResolveTenantBusinessContext middleware permits the scope.
        $this->withinTenant(function () {
            $this->managementUser->companyAssignments()->create([
                'company_id' => $this->company->id,
                'role_id' => $this->managerRole->id,
            ]);
        });

        // Provision a sqlite company database with the full tenant migration set
        // (foundation → triggers) plus the inventory module's company migrations.
        $this->provisionCompanyDatabase($this->company->id);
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
     * Build the company sqlite database using the canonical company migration
     * path set (mirrors CompanyDatabaseManager::companyMigrationPaths()) so the
     * schema is self-contained — foundation/reference tables, media, tax
     * categories, and every module's operational tables all resolve in-DB.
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

        // Minimal, sqlite-compatible migration set sufficient for the catalog
        // tables and their dependencies (media + tax_categories). The full
        // company migration set contains MySQL-specific syntax that sqlite
        // cannot run, so we only pull the foundation/reference tables needed
        // here plus the inventory and tax module company migrations.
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

    protected function authCompany(): static
    {
        return $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->company->id);
    }

    public function test_items_index_returns_200(): void
    {
        $response = $this->authCompany()->getJson('/api/company/inventory/items');

        $response->assertOk();
        $this->assertArrayHasKey('data', $response->json());
    }

    public function test_items_can_be_created_and_retrieved(): void
    {
        // An item_type is required (FK), so seed one first within the company DB.
        $this->withinTenant(function () {
            DB::connection('company')->table('item_types')->insert([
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

        $payload = [
            'name' => 'Test Widget',
            'code' => 'WID-001',
            'item_type_id' => DB::connection('company')->table('item_types')->first()->id,
            'track_inventory' => true,
            'is_active' => true,
        ];

        $create = $this->authCompany()->postJson('/api/company/inventory/items', $payload);

        $create->assertCreated();
        $create->assertJsonFragment(['success' => true]);
        $create->assertJsonFragment(['name' => 'Test Widget']);
        $itemId = $create->json('data.id');

        $show = $this->authCompany()->getJson('/api/company/inventory/items/'.$itemId);

        $show->assertOk();
        $show->assertJsonFragment(['code' => 'WID-001']);
    }

    public function test_brands_crud_is_functional(): void
    {
        $create = $this->authCompany()->postJson('/api/company/inventory/brands', [
            'name' => 'Acme',
            'is_active' => true,
        ]);

        $create->assertCreated();
        $create->assertJsonFragment(['name' => 'Acme']);
        $brandId = $create->json('data.id');

        $this->authCompany()->getJson('/api/company/inventory/brands/'.$brandId)->assertOk();
        $this->authCompany()->putJson('/api/company/inventory/brands/'.$brandId, [
            'name' => 'Acme Updated',
        ])->assertOk();
        $this->authCompany()->deleteJson('/api/company/inventory/brands/'.$brandId)->assertOk();
    }

    public function test_item_types_crud_is_functional(): void
    {
        $create = $this->authCompany()->postJson('/api/company/inventory/item-types', [
            'name' => 'Bundle',
            'code' => 'BUNDLE',
            'pricing_type' => 'tiered',
            'is_active' => true,
        ]);

        $create->assertCreated();
        $create->assertJsonFragment(['name' => 'Bundle']);
        $typeId = $create->json('data.id');

        $this->authCompany()->getJson('/api/company/inventory/item-types/'.$typeId)->assertOk();
        $this->authCompany()->deleteJson('/api/company/inventory/item-types/'.$typeId)->assertOk();
    }

    public function test_routes_are_registered_under_inventory_prefix(): void
    {
        // When no company context / auth is supplied the routes still resolve
        // (they are registered) — unauthenticated hits return 401 rather than 404.
        $response = $this->getJson('/api/company/inventory/items');

        $this->assertNotEquals(404, $response->getStatusCode());
    }
}
