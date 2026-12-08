<?php

declare(strict_types=1);

namespace Tests\Feature\Sales;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use Ibiz\Modules\Masters\Support\MoneyPrecision;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

/**
 * Bootstraps the sales module + a real sqlite company database for the
 * company-tier sales API tests.
 *
 * The whole company migration set uses MySQL-only DDL, so — mirroring
 * InteractsWithPurchaseCompany — this provisions only the sqlite-compatible
 * subset needed for the sales tables and their foreign keys: foundation, the
 * company reference tables, the accounting/inventory/masters/tax module
 * company migrations, and the sales module company migrations.
 */
trait InteractsWithSalesCompany
{
    protected AppModule $salesModule;

    /**
     * Register + install the sales module for the test tenant so the
     * module.enabled:sales gate passes.
     */
    protected function installSalesModule(): void
    {
        $this->salesModule = AppModule::create([
            'key' => 'sales',
            'module_key' => 'sales',
            'display_name' => 'Sales',
            'component_name' => 'TenantSalesVouchers',
            'realms' => ['company'],
            'is_system' => true,
            'is_active' => true,
            'bundle_url' => 'modules/sales/1.0.0/bundle.js',
            'version' => '1.0.0',
            'min_kernel_version' => '2.0.0',
            'min_app_version' => '2.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->salesModule->id,
            'status' => 'enabled',
            'version' => '1.0.0',
            'installed_at' => now(),
        ]);
    }

    /**
     * Bind the management user to the test company so the
     * ResolveTenantBusinessContext scope check permits the X-Company-ID header.
     *
     * The sales write permissions live in the base PermissionRegistry `Sales`
     * group (`sales_document_type:create/edit/delete`, `sales_document:edit`),
     * so the management user already holds them through Super Admin. Re-affirm
     * them here so the test is independent of the seeded role bundle.
     */
    protected function assignManagementUserToCompany(): void
    {
        $this->withinTenant(function (): void {
            $this->managementUser->companyAssignments()->create([
                'company_id' => $this->company->id,
                'role_id' => $this->managerRole->id,
            ]);

            $permissions = [
                'sales_document_type:create',
                'sales_document_type:edit',
                'sales_document_type:delete',
                'sales_document:edit',
            ];
            foreach ($permissions as $permission) {
                Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'api']);
            }
            $this->managementUser->givePermissionTo($permissions);
        });
    }

    /**
     * Create + migrate the sqlite company database for the given company.
     */
    protected function provisionCompanyDatabase(int $companyId): void
    {
        // Fixed path derived from the tenant id: the resolve-company-scope
        // middleware re-derives the company database from the company id via
        // CompanyDatabaseManager (prefix + tenant id + _c + company id), so the
        // file name must match. Keying off $this->tenant->id lets the sales
        // suite pin its own tenant DB (ibiz_salestest) without colliding with
        // concurrent runs on the shared ibiz_test.
        $dbPath = database_path(config('tenancy.database.prefix').$this->tenant->id.'_c'.$companyId);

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
            base_path('packages/modules/billing/database/migrations/company'),
        ];

        // `migrate:fresh` (not `migrate`): a stale sqlite file can survive a
        // Windows handle past the @unlink, and a plain migrate would then no-op
        // against already-migrated tables, leaking a previous run's rows.
        Artisan::call('migrate:fresh', [
            '--database' => 'company',
            '--path' => $paths,
            '--force' => true,
            '--realpath' => true,
        ]);

        DB::purge('company');
    }

    /**
     * Seed the reference data + ledger account bridges a phase-2 posting
     * pipeline test needs in the company database: a customer, sales revenue,
     * output VAT, inventory and COGS company accounts, plus branch, item and
     * sales/credit-note document types.
     *
     * @return array<string, int>
     */
    protected function seedSalesPostingFixtures(): array
    {
        $ids = [];

        $this->withinTenant(function () use (&$ids): void {
            $company = DB::connection('company');

            // Idempotent: a stale sqlite company file can survive a Windows
            // handle and still hold a previous run's seeded branch.
            $existingBranchId = $company->table('branches')->where('code', 'MAIN')->value('id');

            $ids['branch_id'] = $existingBranchId !== null
                ? (int) $existingBranchId
                : (int) $company->table('branches')->insertGetId([
                    'name' => 'Main Branch',
                    'code' => 'MAIN',
                    'is_active' => true,
                    'is_main' => true,
                    'is_warehouse' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

            $ids['customer_id'] = (int) $company->table('company_accounts')->insertGetId([
                'account_id' => 1,
                'code' => 'CUST-001',
                'alias' => 'cust_001',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ([
                'revenue_account_id' => ['LOCAL_TAXABLE_SALES', 'Local Taxable Sales'],
                'output_vat_account_id' => ['OUTPUT_VAT', 'Output VAT'],
                'inventory_account_id' => ['INVENTORY', 'Inventory / Stock Account'],
                'cogs_account_id' => ['COGS', 'Cost of Goods Sold'],
            ] as $key => [$code, $alias]) {
                $ids[$key] = (int) $company->table('company_accounts')->insertGetId([
                    'account_id' => crc32($code),
                    'code' => $code,
                    'alias' => $alias,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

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

            $ids['sales_document_type_id'] = (int) $company->table('sales_document_types')->insertGetId([
                'name' => 'Tax Invoice',
                'code' => 'tax_invoice',
                'alias' => 'INV',
                'is_default' => true,
                'is_system' => false,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $ids['credit_note_type_id'] = (int) $company->table('sales_document_types')->insertGetId([
                'name' => 'Credit Note',
                'code' => 'credit_note',
                'alias' => 'CN',
                'is_default' => false,
                'is_system' => false,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return $ids;
    }

    /**
     * Seed the ledger bridges the held/layaway deposit resolves against (cash
     * and the Advance from Customers liability). Idempotent per code.
     */
    protected function seedHoldLedgerAccounts(): void
    {
        $this->withinTenant(function (): void {
            $company = DB::connection('company');

            foreach ([
                ['CASH', 'CASH'],
                ['ADVANCE_FROM_CUSTOMERS', 'Advance from Customers'],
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
        });
    }

    /**
     * Give the seeded item a stock master with a known cost so sales posting
     * captures a non-zero per-line `unit_cost` snapshot.
     */
    protected function seedStockMaster(int $branchId, int $itemId, int $itemUnitId, int $averageCost, float $quantity): void
    {
        $this->withinTenant(function () use ($branchId, $itemId, $itemUnitId, $averageCost, $quantity): void {
            DB::connection('company')->table('stock_masters')->insert([
                'branch_id' => $branchId,
                'item_id' => $itemId,
                'item_variant_id' => null,
                'item_unit_id' => $itemUnitId,
                'opening_quantity' => $quantity,
                'opening_value' => MoneyPrecision::multiplyByQuantity($averageCost, $quantity),
                'current_quantity' => $quantity,
                'reserved_quantity' => 0,
                'available_quantity' => $quantity,
                'unit_quantity' => $quantity,
                'average_cost' => $averageCost,
                'last_purchase_cost' => $averageCost,
                'minimum_stock_level' => 0,
                'maximum_stock_level' => 0,
                'reorder_level' => 0,
                'stock_status' => 'healthy',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    /**
     * Reference data the POS session tests need: a cash receipt account, cash
     * and card payment methods, two cash denominations, a terminal type and a
     * company-active terminal bound to the sales branch.
     *
     * @param  array<string, int>  $salesFixtures  ids from seedSalesPostingFixtures()
     * @return array<string, int>
     */
    protected function seedPosFixtures(array $salesFixtures): array
    {
        $ids = [];

        $this->withinTenant(function () use (&$ids, $salesFixtures): void {
            $company = DB::connection('company');

            $ids['cash_account_id'] = (int) $company->table('company_accounts')->insertGetId([
                'account_id' => crc32('CASH'),
                'code' => 'CASH',
                'alias' => 'CASH',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $ids['cash_method_id'] = (int) $company->table('payment_methods')->insertGetId([
                'company_account_id' => $ids['cash_account_id'],
                'name' => 'Cash',
                'code' => 'cash',
                'category' => 'cash',
                'is_system' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $ids['card_method_id'] = (int) $company->table('payment_methods')->insertGetId([
                'name' => 'Credit Card',
                'code' => 'card',
                'category' => 'card',
                'is_system' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $ids['currency_id'] = (int) $company->table('currencies')->insertGetId([
                'code' => 'NPR',
                'name' => 'Nepalese Rupee',
                'symbol' => 'Rs',
                'subunit_name' => 'Paisa',
                'subunit_to_unit' => 100,
                'decimal_places' => 2,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $ids['denomination_5000_id'] = (int) $company->table('cash_denominations')->insertGetId([
                'name' => 'Fifty Rupees',
                'code' => '50',
                'value' => 5000,
                'type' => 'note',
                'currency_id' => $ids['currency_id'],
                'is_active' => true,
                'sort_order' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $ids['denomination_1000_id'] = (int) $company->table('cash_denominations')->insertGetId([
                'name' => 'Ten Rupees',
                'code' => '10',
                'value' => 1000,
                'type' => 'note',
                'currency_id' => $ids['currency_id'],
                'is_active' => true,
                'sort_order' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $ids['terminal_type_id'] = (int) $company->table('terminal_types')->insertGetId([
                'name' => 'POS',
                'code' => 'pos',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $ids['terminal_id'] = (int) $company->table('terminals')->insertGetId([
                'company_id' => $this->company->id,
                'branch_id' => $salesFixtures['branch_id'],
                'terminal_type_id' => $ids['terminal_type_id'],
                'terminal_code' => 'TILL-01',
                'name' => 'Front Counter',
                'status' => 'active',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return $ids;
    }

    /**
     * Request builder pre-configured with the tenant header + token and the
     * active company scope.
     */
    protected function authCompany(): static
    {
        return $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->company->id);
    }

    /**
     * Release the company connection and delete its sqlite file.
     */
    protected function cleanupCompanyDatabase(): void
    {
        DB::purge('company');
        config()->offsetUnset('database.connections.company');

        foreach (glob(database_path(config('tenancy.database.prefix').$this->tenant->id.'_c*')) ?: [] as $file) {
            @unlink($file);
        }
    }
}
