<?php

declare(strict_types=1);

namespace Tests\Feature\Purchase;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use Ibiz\Modules\Accounting\Models\Account;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

/**
 * Boots a real sqlite company database for the S4 purchase feature tests
 * (landed cost, approval, reorder proposals, vendor performance).
 *
 * The company migration set uses MySQL-only DDL in places, so — mirroring
 * GoodReceiptNoteApiTest — this provisions the sqlite-compatible slice:
 * foundation, company reference tables, and the masters/accounting/inventory/
 * purchase company migrations. No tamper-trigger migrations (MySQL only).
 *
 * A distinct `purchaseCompanyId` per test class gives each its own sqlite file
 * so sibling tests never race over the shared c1 file.
 */
trait ProvisionsPurchaseCompanyDatabase
{
    protected int $purchaseCompanyId = 7700;

    protected int $purchaseItemId;

    protected int $purchaseItemUnitId;

    protected int $purchaseItemTypeId;

    protected int $purchaseSupplierAccountId;

    protected int $inventoryAccountId;

    protected int $supplierPayableAccountId;

    /**
     * Install the purchase module + create the company, its account bridge and
     * a supplier account. Call from setUp() after parent::setUp().
     *
     * @param  array<int, string>  $permissions
     */
    protected function bootPurchaseCompany(array $permissions): void
    {
        $module = AppModule::create([
            'key' => 'purchase',
            'module_key' => 'purchase',
            'display_name' => 'Purchase',
            'component_name' => 'TenantPurchaseDashboard',
            'realms' => ['company'],
            'is_system' => true,
            'is_active' => true,
            'bundle_url' => 'modules/purchase/1.0.0/bundle.js',
            'version' => '1.0.0',
            'min_kernel_version' => '2.0.0',
            'min_app_version' => '2.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $module->id,
            'status' => 'enabled',
            'version' => '1.0.0',
            'installed_at' => now(),
        ]);

        $this->withinTenant(function () use ($permissions): void {
            DB::table('companies')->insert([
                'id' => $this->purchaseCompanyId,
                'name' => 'S4 Purchase Company',
                'date_type' => 'AD',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->managementUser->companyAssignments()->create([
                'company_id' => $this->purchaseCompanyId,
                'role_id' => $this->managerRole->id,
            ]);

            $this->purchaseSupplierAccountId = Account::create([
                'name' => 'S4 Supplier',
                'default_balance_type' => 'C',
                'is_active' => true,
            ])->id;

            foreach ($permissions as $permission) {
                Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'api']);
            }

            $this->managementUser->givePermissionTo($permissions);
        });

        $this->provisionPurchaseCompanyDatabase();
    }

    /**
     * @return array<int, string>
     */
    protected function purchaseCompanyMigrationPaths(): array
    {
        return [
            database_path('migrations/tenant/00_foundation'),
            database_path('migrations/tenant/01_company'),
            base_path('packages/modules/masters/database/migrations/company'),
            base_path('packages/modules/accounting/database/migrations/company'),
            base_path('packages/modules/inventory/database/migrations/company'),
            base_path('packages/modules/tax/database/migrations/company'),
            base_path('packages/modules/purchase/database/migrations/company'),
        ];
    }

    protected function provisionPurchaseCompanyDatabase(): void
    {
        $dbPath = database_path('ibiz_test_c'.$this->purchaseCompanyId);

        @unlink($dbPath);
        touch($dbPath);

        config([
            'database.connections.company' => [
                'driver' => 'sqlite',
                'database' => $dbPath,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);

        DB::purge('company');

        Artisan::call('migrate', [
            '--database' => 'company',
            '--path' => $this->purchaseCompanyMigrationPaths(),
            '--force' => true,
            '--realpath' => true,
        ]);

        DB::purge('company');

        $this->seedPurchaseCompanyFixtures();
    }

    protected function seedPurchaseCompanyFixtures(): void
    {
        $company = DB::connection('company');

        $this->purchaseItemTypeId = (int) $company->table('item_types')->insertGetId([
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

        $this->purchaseItemId = (int) $company->table('items')->insertGetId([
            'name' => 'Widget',
            'slug' => 'widget',
            'code' => 'WID-1',
            'item_type_id' => $this->purchaseItemTypeId,
            'reorder_level' => 10,
            'track_inventory' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->purchaseItemUnitId = (int) $company->table('item_units')->insertGetId([
            'item_id' => $this->purchaseItemId,
            'name' => 'Piece',
            'short_name' => 'pc',
            'conversion_factor' => 1,
            'is_main' => true,
            'is_active' => true,
            'category' => 'count',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->inventoryAccountId = (int) $company->table('company_accounts')->insertGetId([
            'account_id' => $this->purchaseSupplierAccountId,
            'alias' => 'Inventory / Stock',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->supplierPayableAccountId = (int) $company->table('company_accounts')->insertGetId([
            'account_id' => $this->purchaseSupplierAccountId,
            'alias' => 'Sundry Creditors',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function cleanupPurchaseCompany(): void
    {
        DB::purge('company');
        config()->offsetUnset('database.connections.company');

        foreach ([
            database_path('ibiz_test_c'.$this->purchaseCompanyId),
            database_path('ibiz_test_c'.$this->purchaseCompanyId.'-journal'),
        ] as $file) {
            @unlink($file);
        }
    }

    protected function authCompany(): static
    {
        return $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->purchaseCompanyId);
    }
}
