<?php

declare(strict_types=1);

namespace Tests\Feature\Cafe;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

/**
 * Bootstraps the cafe module + a real sqlite company database for the
 * company-tier cafe API tests (mirrors the hrm/appointments harnesses).
 *
 * Cafe is a newer module whose permissions are not (yet) part of the shared
 * PermissionRegistry, so this trait seeds and grants them directly.
 */
trait InteractsWithCafeCompany
{
    protected AppModule $cafeModule;

    /**
     * @return array<int, string>
     */
    protected function cafePermissions(): array
    {
        return [
            'cafe_table:view', 'cafe_table:create', 'cafe_table:edit', 'cafe_table:delete',
            'cafe_order:view', 'cafe_order:create', 'cafe_order:edit', 'cafe_order:delete', 'cafe_order:complete',
            'cafe_order_line:view', 'cafe_order_line:create', 'cafe_order_line:delete',
            'cafe_menu:view', 'cafe_menu:manage',
            'cafe_station:view', 'cafe_station:manage',
            'cafe_recipe:view', 'cafe_recipe:manage',
            'cafe_kds:view', 'cafe_kds:manage',
        ];
    }

    protected function installCafeModule(): void
    {
        $this->cafeModule = AppModule::create([
            'key' => 'cafe',
            'module_key' => 'cafe',
            'display_name' => 'Cafe',
            'component_name' => 'TenantCafe',
            'realms' => ['company'],
            'is_system' => false,
            'is_active' => true,
            'bundle_url' => 'modules/cafe/1.0.0/bundle.js',
            'version' => '1.0.0',
            'min_kernel_version' => '2.0.0',
            'min_app_version' => '2.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
            'table_prefixes' => ['cafe_'],
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->cafeModule->id,
            'status' => 'enabled',
            'version' => '1.0.0',
            'installed_at' => now(),
        ]);
    }

    protected function grantCafePermissions(): void
    {
        $this->withinTenant(function (): void {
            foreach ($this->cafePermissions() as $permission) {
                Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'api']);
            }

            $this->managementUser->givePermissionTo($this->cafePermissions());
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
            database_path('migrations/tenant/01_company'),
            database_path('migrations/tenant/12_promotion'),
            database_path('migrations/tenant/14_terminal'),
            base_path('packages/modules/accounting/database/migrations/company'),
            base_path('packages/modules/inventory/database/migrations/company'),
            base_path('packages/modules/masters/database/migrations/company'),
            base_path('packages/modules/tax/database/migrations/company'),
            base_path('packages/modules/sales/database/migrations/company'),
            base_path('packages/modules/cafe/database/migrations/company'),
        ];

        Artisan::call('migrate', [
            '--database' => 'company',
            '--path' => $paths,
            '--force' => true,
            '--realpath' => true,
        ]);

        $this->seedCafeChart();

        DB::purge('company');
    }

    /**
     * Seed the ledger bridges the core sale posting resolves against
     * (customer receivable, sales revenue, output VAT, inventory, COGS),
     * mirroring the universal chart codes.
     */
    protected function seedCafeChart(): void
    {
        $company = DB::connection('company');

        foreach ([
            ['SUNDRY_DEBTORS', 'Sundry Debtors'],
            ['SERVICE_SALES', 'Service Sales'],
            ['OUTPUT_VAT', 'Output VAT'],
            ['INVENTORY', 'Inventory / Stock Account'],
            ['COGS', 'Cost of Goods Sold'],
            ['CASH', 'Cash Account'],
            ['BANK', 'Bank Account'],
        ] as [$code, $alias]) {
            if ($company->table('company_accounts')->where('code', $code)->exists()) {
                continue;
            }

            $company->table('company_accounts')->insert([
                'account_id' => crc32($code),
                'code' => $code,
                'alias' => $alias,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Seed an inventory item (with its item type) in the company database so
     * order lines have a real `item_id` to point at.
     */
    protected function seedInventoryItem(string $code): int
    {
        return $this->withinCompany(function () use ($code): int {
            $company = DB::connection('company');

            $typeId = (int) $company->table('item_types')->insertGetId([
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

            $itemId = (int) $company->table('items')->insertGetId([
                'name' => 'Item '.$code,
                'slug' => 'item-'.strtolower($code),
                'code' => $code,
                'item_type_id' => $typeId,
                'track_inventory' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // A main unit is required for the item to be sold as a sale line.
            $unitId = (int) $company->table('item_units')->insertGetId([
                'item_id' => $itemId,
                'name' => 'Piece',
                'short_name' => 'pc',
                'conversion_factor' => 1,
                'is_main' => true,
                'is_active' => true,
                'category' => 'count',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Stock on hand so the sale can post a stock OUT movement.
            $branchId = (int) ($company->table('branches')->where('code', 'MAIN')->value('id')
                ?? $company->table('branches')->insertGetId([
                    'name' => 'Main Branch',
                    'code' => 'MAIN',
                    'is_active' => true,
                    'is_main' => true,
                    'is_warehouse' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]));

            $company->table('stock_masters')->insert([
                'branch_id' => $branchId,
                'item_id' => $itemId,
                'item_variant_id' => null,
                'item_unit_id' => $unitId,
                'opening_quantity' => 1000,
                'opening_value' => 100000,
                'current_quantity' => 1000,
                'reserved_quantity' => 0,
                'available_quantity' => 1000,
                'unit_quantity' => 1000,
                'average_cost' => 100,
                'last_purchase_cost' => 100,
                'minimum_stock_level' => 0,
                'maximum_stock_level' => 0,
                'reorder_level' => 0,
                'stock_status' => 'healthy',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $itemId;
        });
    }

    protected function authCompany(): static
    {
        return $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->company->id);
    }

    protected function withinCompany(callable $callback): mixed
    {
        return $this->withinTenant(function () use ($callback): mixed {
            config(['tenant.company_id' => $this->company->id]);

            return $callback();
        });
    }

    protected function cleanupCompanyDatabase(): void
    {
        DB::purge('company');
        config()->offsetUnset('database.connections.company');

        foreach (glob(database_path('ibiz_test_c*')) ?: [] as $file) {
            @unlink($file);
        }
    }
}
