<?php

declare(strict_types=1);

namespace Tests\Feature\Purchase;

use App\Services\Accounting\VoucherPostingService;
use Ibiz\Modules\Masters\Services\CompanyMoneyPrecision;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * Created/posted company-tier documents snapshot the company's money precision
 * (R58/R59) so a later `CompanyCurrencySetting` change can never reinterpret
 * the amounts already stored on the document.
 *
 * The tenant and company sqlite databases use class-unique names so parallel
 * test runs (and lock-holding dev workers) cannot collide on `database/ibiz_test`.
 */
class PurchaseMoneyPrecisionSnapshotTest extends TenantTestCase
{
    use InteractsWithPurchaseCompany;

    private const TENANT_DB_PREFIX = 'ibiz_mpsnap_';

    private int $currencyId;

    private int $branchId;

    private int $itemId;

    private int $itemUnitId;

    private int $purchaseTypeId;

    private int $supplierAccountId;

    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $app['config']->set('tenancy.database.prefix', self::TENANT_DB_PREFIX);

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->installPurchaseModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
        $this->seedFixtures();
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_purchase_order_creation_snapshots_money_precision(): void
    {
        $this->seedCurrencySetting(
            factor: 1000,
            calculationScale: 3,
            postingScale: 2,
            roundingMethod: 'down',
        );

        $data = $this->createOrder();

        $this->assertSame(1000, $data['amount_factor']);
        $this->assertSame(3, $data['calculation_scale']);
        $this->assertSame(2, $data['posting_scale']);
        $this->assertSame('down', $data['rounding_method']);
        $this->assertSame($this->currencyId, $data['currency_id']);
        $this->assertSame('NPR', $data['currency_code']);

        $row = DB::connection('company')->table('purchase_orders')->find($data['id']);

        $this->assertSame(1000, (int) $row->amount_factor);
        $this->assertSame(3, (int) $row->calculation_scale);
        $this->assertSame(2, (int) $row->posting_scale);
        $this->assertSame('down', $row->rounding_method);
        $this->assertSame($this->currencyId, (int) $row->currency_id);
        $this->assertSame('NPR', $row->currency_code);
    }

    public function test_voucher_posting_snapshots_money_precision(): void
    {
        $this->seedCurrencySetting(
            factor: 1000,
            calculationScale: 3,
            postingScale: 2,
            roundingMethod: 'half_up',
        );

        $now = now();
        $company = DB::connection('company');

        $voucherTypeId = (int) $company->table('voucher_types')->insertGetId([
            'code' => 'JRN',
            'name' => 'Journal Voucher',
            'affects_inventory' => 'no',
            'affects_accounting' => 'yes',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $debitAccountId = (int) $company->table('company_accounts')->insertGetId([
            'account_id' => 1,
            'code' => 'CASH',
            'alias' => 'Cash',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $creditAccountId = (int) $company->table('company_accounts')->insertGetId([
            'account_id' => 2,
            'code' => 'SALES',
            'alias' => 'Sales',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->withCompanyContext(function () use ($voucherTypeId, $debitAccountId, $creditAccountId): void {
            app(VoucherPostingService::class)->post([
                'number' => 'JV-1',
                'date' => '2025-01-15',
                'voucher_type_id' => $voucherTypeId,
                'narration' => 'Snapshot test',
                'source_type' => 'money_precision_test',
                'source_id' => 1,
                'entries' => [
                    ['account_id' => $debitAccountId, 'type' => 'D', 'amount' => 100000],
                    ['account_id' => $creditAccountId, 'type' => 'C', 'amount' => 100000],
                ],
            ]);
        });

        $voucher = DB::connection('company')->table('vouchers')->where('number', 'JV-1')->first();

        $this->assertNotNull($voucher);
        $this->assertSame(1000, (int) $voucher->amount_factor);
        $this->assertSame(3, (int) $voucher->calculation_scale);
        $this->assertSame(2, (int) $voucher->posting_scale);
        $this->assertSame('half_up', $voucher->rounding_method);
        $this->assertSame($this->currencyId, (int) $voucher->currency_id);
        $this->assertSame('NPR', $voucher->currency_code);
    }

    public function test_setting_change_does_not_reinterpret_existing_document(): void
    {
        $this->seedCurrencySetting(
            factor: 100,
            calculationScale: 2,
            postingScale: 2,
            roundingMethod: 'half_up',
        );

        $first = $this->createOrder();

        // The company later switches to factor 1000 with a different rounding.
        DB::connection('company')->table('company_currency_settings')->update([
            'calculation_factor' => 1000,
            'calculation_scale' => 3,
            'rounding_method' => 'down',
            'updated_at' => now(),
        ]);

        app(CompanyMoneyPrecision::class)->forget();

        $stored = DB::connection('company')->table('purchase_orders')->find($first['id']);

        // The document keeps the precision it was created with ...
        $this->assertSame(100, (int) $stored->amount_factor);
        $this->assertSame(2, (int) $stored->calculation_scale);
        $this->assertSame('half_up', $stored->rounding_method);
        $this->assertSame($this->currencyId, (int) $stored->currency_id);
        // ... and its amounts are untouched.
        $this->assertSame((int) $first['total_amount'], (int) $stored->total_amount);

        // A document created after the change snapshots the new precision.
        $second = $this->createOrder();
        $this->assertSame(1000, $second['amount_factor']);
        $this->assertSame('down', $second['rounding_method']);

        $reloaded = DB::connection('company')->table('purchase_orders')->find($first['id']);
        $this->assertSame(100, (int) $reloaded->amount_factor);
    }

    /**
     * Build the sqlite company database from the company-tier migration set,
     * using a class-unique file name so parallel runs cannot collide.
     */
    protected function provisionCompanyDatabase(int $companyId): void
    {
        $dbPath = $this->companyDatabasePath($companyId);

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
            base_path('packages/modules/accounting/database/migrations/company'),
            base_path('packages/modules/inventory/database/migrations/company'),
            base_path('packages/modules/masters/database/migrations/company'),
            base_path('packages/modules/tax/database/migrations/company'),
            base_path('packages/modules/purchase/database/migrations/company'),
        ];

        Artisan::call('migrate', [
            '--database' => 'company',
            '--path' => $paths,
            '--force' => true,
            '--realpath' => true,
        ]);

        DB::purge('company');
    }

    protected function cleanupCompanyDatabase(): void
    {
        DB::purge('company');
        config()->offsetUnset('database.connections.company');

        foreach (glob(database_path(self::TENANT_DB_PREFIX.'test_c*')) ?: [] as $file) {
            @unlink($file);
        }
    }

    /**
     * The runtime company-context resolver derives the company database name
     * from the tenant prefix: <prefix><tenant-id>_c<company-id>.
     */
    private function companyDatabasePath(int $companyId): string
    {
        return database_path(self::TENANT_DB_PREFIX.'test_c'.$companyId);
    }

    /**
     * Run a callback with the active company context so CompanyScoped models
     * (and the money-precision stamper) resolve the company connection.
     */
    private function withCompanyContext(callable $callback): mixed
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

    private function seedCurrencySetting(
        int $factor,
        int $calculationScale,
        int $postingScale,
        string $roundingMethod,
    ): void {
        $now = now();

        $this->currencyId = (int) DB::connection('company')->table('currencies')->insertGetId([
            'code' => 'NPR',
            'name' => 'Nepalese Rupee',
            'subunit_name' => 'Paisa',
            'subunit_to_unit' => 100,
            'decimal_places' => 2,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::connection('company')->table('company_currency_settings')->insert([
            'base_currency_id' => $this->currencyId,
            'display_currency_id' => null,
            'allow_multi_currency' => false,
            'currency_format_type' => 'south_asian',
            'thousand_separator' => ',',
            'decimal_separator' => '.',
            'decimal_places' => 2,
            'calculation_factor' => $factor,
            'calculation_scale' => $calculationScale,
            'display_scale' => 2,
            'posting_scale' => $postingScale,
            'show_symbol' => true,
            'symbol_position' => 'before',
            'show_symbol_space' => true,
            'show_code' => false,
            'rounding_method' => $roundingMethod,
            'rounding_precision' => 2,
            'amount_in_words_language' => 'en',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function seedFixtures(): void
    {
        $now = now();

        $this->withinTenant(function () use ($now): void {
            $this->supplierAccountId = (int) DB::table('accounts')->insertGetId([
                'name' => 'Test Supplier',
                'code' => 'SUP-001',
                'default_balance_type' => 'C',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });

        $company = DB::connection('company');

        $this->branchId = (int) $company->table('branches')->insertGetId([
            'name' => 'Main Branch',
            'code' => 'MAIN',
            'is_active' => true,
            'is_main' => true,
            'is_warehouse' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $itemTypeId = (int) $company->table('item_types')->insertGetId([
            'name' => 'Simple',
            'slug' => 'simple',
            'code' => 'SIMPLE',
            'track_inventory' => true,
            'is_physical' => true,
            'pricing_type' => 'simple',
            'is_active' => true,
            'sort_order' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->itemId = (int) $company->table('items')->insertGetId([
            'name' => 'Test Widget',
            'slug' => 'test-widget',
            'code' => 'WID-001',
            'item_type_id' => $itemTypeId,
            'track_inventory' => true,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->itemUnitId = (int) $company->table('item_units')->insertGetId([
            'item_id' => $this->itemId,
            'name' => 'Piece',
            'short_name' => 'pc',
            'conversion_factor' => 1,
            'is_main' => true,
            'is_active' => true,
            'category' => 'count',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->purchaseTypeId = (int) $company->table('purchase_types')->insertGetId([
            'name' => 'Local Goods',
            'code' => 'LOC_GOODS',
            'purchase_nature' => 'local_goods',
            'tax_mode' => 'taxable',
            'inventory_effect' => true,
            'accounting_effect' => true,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function createOrder(): array
    {
        return $this->authCompany()
            ->postJson('/api/company/purchase/purchase-orders', [
                'branch_id' => $this->branchId,
                'purchase_type_id' => $this->purchaseTypeId,
                'supplier_account_id' => $this->supplierAccountId,
                'order_date' => now()->toDateString(),
                'shipping_cost' => 0,
                'items' => [
                    [
                        'item_id' => $this->itemId,
                        'item_unit_id' => $this->itemUnitId,
                        'quantity_ordered' => 3,
                        'unit_cost' => 1000,
                        'tax_amount' => 100,
                        'discount_amount' => 0,
                    ],
                ],
            ])
            ->assertCreated()
            ->json('data');
    }
}
