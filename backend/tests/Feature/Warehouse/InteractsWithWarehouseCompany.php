<?php

declare(strict_types=1);

namespace Tests\Feature\Warehouse;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use App\Services\Modules\ModuleManifestParser;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Bootstraps the warehouse module + a real sqlite company database for the
 * company-tier warehouse API tests.
 *
 * The company database uses only the sqlite-compatible subset the module
 * needs: foundation, 01_company reference tables and the accounting /
 * inventory / masters / tax / warehouse company migrations. The module's
 * Spatie permissions are read from payloads/permissions.yaml and granted to
 * the management user (warehouse is not part of the core PermissionRegistry).
 */
trait InteractsWithWarehouseCompany
{
    protected AppModule $warehouseModule;

    /** @var array<string, int> */
    protected array $fixtures = [];

    protected function installWarehouseModule(): void
    {
        $this->warehouseModule = AppModule::create([
            'key' => 'warehouse',
            'module_key' => 'warehouse',
            'display_name' => 'Warehouse',
            'component_name' => 'TenantWarehouse',
            'realms' => ['company'],
            'is_system' => false,
            'is_active' => true,
            'version' => '1.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
            'table_prefixes' => ['wh_'],
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->warehouseModule->id,
            'status' => 'enabled',
            'version' => '1.0.0',
            'installed_at' => now(),
        ]);

        // Warehouse requires inventory; install it too so the shared stock
        // routes (opening-stock seeding, movement conduit) are reachable.
        $inventory = AppModule::create([
            'key' => 'inventory',
            'module_key' => 'inventory',
            'display_name' => 'Inventory',
            'component_name' => 'TenantInventoryDashboard',
            'realms' => ['company'],
            'is_system' => true,
            'is_active' => true,
            'version' => '1.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $inventory->id,
            'status' => 'enabled',
            'version' => '1.0.0',
            'installed_at' => now(),
        ]);

        $permissions = app(ModuleManifestParser::class)
            ->parsePermissions(base_path('packages/modules/warehouse'));

        $this->withinTenant(function () use ($permissions): void {
            foreach ($permissions as $permission) {
                Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'api']);
            }

            $this->managementUser->givePermissionTo($permissions);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });
    }

    protected function assignManagementUserToCompany(): void
    {
        $this->withinTenant(function (): void {
            $this->managementUser->companyAssignments()->create([
                'company_id' => $this->company->id,
                'role_id' => $this->managerRole->id,
            ]);
        });
    }

    protected function provisionCompanyDatabase(int $companyId): void
    {
        $dbPath = database_path('ibiz_whtest_c'.$companyId);

        DB::purge('company');

        if (is_file($dbPath)) {
            @unlink($dbPath);
        }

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

        Artisan::call('migrate:fresh', [
            '--database' => 'company',
            '--path' => [
                database_path('migrations/tenant/00_foundation'),
                database_path('migrations/tenant/01_company'),
                base_path('packages/modules/accounting/database/migrations/company'),
                base_path('packages/modules/inventory/database/migrations/company'),
                base_path('packages/modules/masters/database/migrations/company'),
                base_path('packages/modules/tax/database/migrations/company'),
                base_path('packages/modules/warehouse/database/migrations/company'),
            ],
            '--force' => true,
            '--realpath' => true,
        ]);

        DB::purge('company');
    }

    /**
     * Seed branch/fiscal-year/item reference data the warehouse APIs need.
     *
     * @return array<string, int>
     */
    protected function seedWarehouseFixtures(): array
    {
        $ids = [];

        $this->withinTenant(function () use (&$ids): void {
            $company = DB::connection('company');

            $ids['branch_id'] = (int) $company->table('branches')->insertGetId([
                'name' => 'Main Branch',
                'code' => 'MAIN',
                'is_active' => true,
                'is_main' => true,
                'is_warehouse' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $ids['fiscal_year_id'] = (int) $company->table('fiscal_years')->insertGetId([
                'rank' => 1,
                'name' => 'FY 2081/82',
                'code' => 'FY2081',
                'start_date' => '2024-07-17',
                'end_date' => '2025-07-16',
                'is_current' => true,
                'allow_entry' => true,
                'is_active' => true,
                'is_closed' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $ids['item_type_id'] = (int) $company->table('item_types')->insertGetId([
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

            $ids['item_id'] = (int) $company->table('items')->insertGetId([
                'name' => 'Test Widget',
                'slug' => 'test-widget',
                'code' => 'WID-001',
                'item_type_id' => $ids['item_type_id'],
                'track_inventory' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $ids['item_unit_id'] = (int) $company->table('item_units')->insertGetId([
                'item_id' => $ids['item_id'],
                'name' => 'Piece',
                'short_name' => 'pc',
                'conversion_factor' => 1,
                'is_main' => true,
                'is_active' => true,
                'category' => 'count',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $ids['second_item_id'] = (int) $company->table('items')->insertGetId([
                'name' => 'Slow Mover',
                'slug' => 'slow-mover',
                'code' => 'SLW-001',
                'item_type_id' => $ids['item_type_id'],
                'track_inventory' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $ids['second_item_unit_id'] = (int) $company->table('item_units')->insertGetId([
                'item_id' => $ids['second_item_id'],
                'name' => 'Piece',
                'short_name' => 'pc',
                'conversion_factor' => 1,
                'is_main' => true,
                'is_active' => true,
                'category' => 'count',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->fixtures = $ids;

        return $ids;
    }

    protected function authCompany(): static
    {
        return $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->company->id);
    }

    /**
     * Run a callback with tenancy + the active company so CompanyScoped models
     * (and direct service calls) resolve to the `company` connection.
     */
    protected function withinCompanyContext(callable $callback): mixed
    {
        tenancy()->initialize($this->tenant);
        config(['tenant.company_id' => $this->company->id]);

        try {
            return $callback();
        } finally {
            config(['tenant.company_id' => null]);
            tenancy()->end();
        }
    }

    protected function cleanupCompanyDatabase(): void
    {
        DB::purge('company');
        config()->offsetUnset('database.connections.company');

        foreach (glob(database_path('ibiz_whtest_c*')) ?: [] as $file) {
            @unlink($file);
        }
    }

    /**
     * Seed stock for an item via the inventory opening-stock API (the only stock
     * conduit is StockMovementService, R3).
     */
    protected function seedStock(int $itemId, int $unitId, float $quantity, int $unitCost = 100): void
    {
        $this->authCompany()->postJson('/api/company/inventory/opening-stocks', [
            'branch_id' => $this->fixtures['branch_id'],
            'item_id' => $itemId,
            'item_unit_id' => $unitId,
            'quantity' => $quantity,
            'unit_cost' => $unitCost,
            'fiscal_year_id' => $this->fixtures['fiscal_year_id'],
        ])->assertStatus(201);
    }

    protected function stockQuantity(int $itemId, int $unitId): float
    {
        return (float) DB::connection('company')->table('stock_masters')
            ->where('branch_id', $this->fixtures['branch_id'])
            ->where('item_id', $itemId)
            ->where('item_unit_id', $unitId)
            ->value('current_quantity');
    }
}
