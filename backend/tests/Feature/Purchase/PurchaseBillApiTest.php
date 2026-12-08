<?php

declare(strict_types=1);

namespace Tests\Feature\Purchase;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use Ibiz\Modules\Inventory\Models\Stock\StockMaster;
use Ibiz\Modules\Inventory\Models\Stock\StockTransaction;
use Ibiz\Modules\Purchase\Models\PurchaseBill;
use Ibiz\Modules\Purchase\Models\PurchaseBillItem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TenantTestCase;

/**
 * Purchase Bill API — draft CRUD, server-authoritative totals, preview blocker
 * set, idempotent voucher + stock posting.
 *
 * Provisions a sqlite company database (mirroring CompanyDatabaseManager's
 * company migration set, minus the MySQL-only tamper triggers) and seeds the
 * minimal reference rows the bill needs.
 *
 * The tenant database prefix is made unique for this class so parallel test
 * runs (and lock-holding dev workers) cannot collide on `database/ibiz_test`.
 */
class PurchaseBillApiTest extends TenantTestCase
{
    use RefreshDatabase;

    private const TENANT_DB_PREFIX = 'ibiz_pbtest_';

    private const COMPANY_PERMISSIONS = [
        'purchase_bill:view',
        'purchase_bill:create',
        'purchase_bill:edit',
        'purchase_bill:delete',
        'purchase_bill:post',
        'purchase_bill:cancel',
    ];

    protected AppModule $module;

    protected int $fiscalYearId;

    protected int $itemId;

    protected int $itemUnitId;

    protected int $purchaseTypeId;

    protected int $supplierAccountId;

    /**
     * Pin a class-unique tenant database prefix before the tenant is created,
     * so parallel runs and lock-holding dev workers cannot collide on the
     * shared `database/ibiz_test` sqlite file.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $app['config']->set('tenancy.database.prefix', self::TENANT_DB_PREFIX);

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->module = AppModule::create([
            'key' => 'purchase',
            'module_key' => 'purchase',
            'display_name' => 'Purchase',
            'component_name' => 'TenantPurchaseDashboard',
            'realms' => ['company'],
            'is_system' => false,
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
            'app_module_id' => $this->module->id,
            'status' => 'enabled',
            'version' => '1.0.0',
            'installed_at' => now(),
        ]);

        $this->withinTenant(function (): void {
            $this->managementUser->companyAssignments()->create([
                'company_id' => $this->company->id,
                'role_id' => $this->managerRole->id,
            ]);

            foreach (self::COMPANY_PERMISSIONS as $permission) {
                Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'api']);
            }

            $this->managementUser->givePermissionTo(self::COMPANY_PERMISSIONS);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });

        $this->provisionCompanyDatabase($this->company->id);
        $this->seedCompanyReferenceData();
    }

    protected function tearDown(): void
    {
        DB::purge('company');
        config()->offsetUnset('database.connections.company');

        foreach (glob(database_path(self::TENANT_DB_PREFIX.'*')) ?: [] as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    private function companyDatabasePath(int $companyId): string
    {
        return database_path(self::TENANT_DB_PREFIX.'test_c'.$companyId);
    }

    /**
     * Build the company sqlite database from the company-tier migration set,
     * excluding the MySQL-only tamper-protection triggers.
     */
    protected function provisionCompanyDatabase(int $companyId): void
    {
        $dbPath = $this->companyDatabasePath($companyId);

        // Start from a clean file — a previous test's connection may not have
        // released the file on Windows, leaving stale tables/rows behind.
        if (is_file($dbPath)) {
            @unlink($dbPath);
        }

        $staleFile = is_file($dbPath);

        if (! $staleFile) {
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

        // If the stale file could not be removed (still open elsewhere), drop
        // every table so the migration run starts from an empty schema.
        if (is_file($dbPath) && $staleFile) {
            Schema::connection('company')->dropAllTables();
        }

        $paths = [
            database_path('migrations/tenant/00_foundation'),
            database_path('migrations/tenant/01_company'),
            base_path('packages/modules/masters/database/migrations/company'),
            base_path('packages/modules/tax/database/migrations/company'),
            base_path('packages/modules/accounting/database/migrations/company'),
            base_path('packages/modules/billing/database/migrations/company'),
            base_path('packages/modules/parties/database/migrations/company'),
            base_path('packages/modules/inventory/database/migrations/company'),
            base_path('packages/modules/purchase/database/migrations/company'),
            database_path('migrations/tenant/13_nepal'),
        ];

        Artisan::call('migrate', [
            '--database' => 'company',
            '--path' => $paths,
            '--force' => true,
            '--realpath' => true,
        ]);

        DB::purge('company');
    }

    protected function seedCompanyReferenceData(): void
    {
        $now = now();
        $company = DB::connection('company');

        $this->fiscalYearId = (int) $company->table('fiscal_years')->insertGetId([
            'rank' => 1,
            'name' => '2081/82',
            'code' => '2081-82',
            'start_date' => '2024-07-17',
            'end_date' => '2025-07-16',
            'is_current' => true,
            'allow_entry' => true,
            'is_active' => true,
            'is_closed' => false,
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
            'name' => 'Widget',
            'slug' => 'widget',
            'code' => 'WID-1',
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

        $purchaseAccountId = (int) $company->table('company_accounts')->insertGetId([
            'account_id' => 1,
            'code' => 'PURCHASE',
            'alias' => 'Purchase',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $company->table('company_accounts')->insert([
            [
                'account_id' => 2,
                'code' => 'INPUT_VAT',
                'alias' => 'Input VAT',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'account_id' => 3,
                'code' => 'SUNDRY_CREDITORS',
                'alias' => 'Sundry Creditors',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        $this->supplierAccountId = (int) $company->table('company_accounts')
            ->where('code', 'SUNDRY_CREDITORS')->value('id');

        $company->table('voucher_types')->insert([
            'code' => 'PUR',
            'name' => 'Purchase Voucher',
            'affects_inventory' => 'no',
            'affects_accounting' => 'yes',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->purchaseTypeId = (int) $company->table('purchase_types')->insertGetId([
            'name' => 'Local Purchase',
            'alias' => 'Local Purchase',
            'print_name' => 'Local Purchase',
            'code' => 'LP',
            'purchase_nature' => 'local',
            'tax_mode' => 'taxable',
            'default_company_account_id' => $purchaseAccountId,
            'inventory_effect' => true,
            'accounting_effect' => true,
            'bill_sundry_enabled' => true,
            'tds_applicable' => false,
            'excise_applicable' => false,
            'vat_claimable' => true,
            'reverse_charge_applicable' => false,
            'allow_item_entry' => true,
            'allow_service_entry' => false,
            'allow_expense_entry' => false,
            'require_supplier_invoice_no' => false,
            'require_customs_document' => false,
            'require_pan_vat_no' => false,
            'affect_costing' => true,
            'is_default' => true,
            'is_system' => false,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $company->table('stock_transaction_types')->insert([
            'code' => 'purchase_in',
            'name' => 'Purchase In',
            'movement_type' => 'in',
            'affects_valuation' => true,
            'affects_accounting' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    protected function authCompany(): static
    {
        return $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->company->id);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function billPayload(array $items, array $overrides = []): array
    {
        return array_merge([
            'fiscal_year_id' => $this->fiscalYearId,
            'supplier_account_id' => $this->supplierAccountId,
            'purchase_type_id' => $this->purchaseTypeId,
            'supplier_bill_no' => 'SUP-001',
            'bill_date' => '2025-01-15',
            'due_date' => '2025-02-15',
            'notes' => 'Test bill',
            'items' => $items,
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function directItem(array $overrides = []): array
    {
        return array_merge([
            'item_id' => $this->itemId,
            'item_unit_id' => $this->itemUnitId,
            'quantity' => 3,
            'rate' => 10000,
            'discount_amount' => 500,
            'tax_amount' => 1300,
        ], $overrides);
    }

    private function createDirectBill(): int
    {
        $response = $this->authCompany()->postJson(
            '/api/company/purchase/purchase-bills',
            $this->billPayload([$this->directItem()])
        );

        $response->assertCreated();

        return (int) $response->json('data.id');
    }

    public function test_store_rejects_client_supplied_totals_and_bill_number(): void
    {
        $response = $this->authCompany()->postJson(
            '/api/company/purchase/purchase-bills',
            $this->billPayload([$this->directItem()], [
                'bill_no' => 'HACK-1',
                'subtotal' => 1,
                'grand_total' => 1,
            ])
        );

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['bill_no', 'subtotal', 'grand_total']);
    }

    public function test_store_recomputes_totals_from_lines(): void
    {
        $response = $this->authCompany()->postJson(
            '/api/company/purchase/purchase-bills',
            $this->billPayload([$this->directItem()])
        );

        $response->assertCreated()
            ->assertJsonPath('data.subtotal', 30000)
            ->assertJsonPath('data.discount_total', 500)
            ->assertJsonPath('data.tax_total', 1300)
            ->assertJsonPath('data.grand_total', 30800)
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.supplier_id', $this->supplierAccountId);

        $this->assertNotEmpty($response->json('data.bill_no'));

        $item = PurchaseBillItem::query()->firstOrFail();
        $this->assertSame(30800, (int) $item->line_total);
    }

    public function test_preview_is_ready_and_balanced_for_a_direct_bill(): void
    {
        $billId = $this->createDirectBill();

        $response = $this->authCompany()->getJson(
            '/api/company/purchase/purchase-bills/'.$billId.'/preview'
        );

        $response->assertOk()
            ->assertJsonPath('data.status', 'READY')
            ->assertJsonPath('data.mode', 'direct_bill')
            ->assertJsonPath('data.can_post', true)
            ->assertJsonPath('data.voucher_preview.balanced', true)
            ->assertJsonPath('data.voucher_preview.debit_total', 30800)
            ->assertJsonPath('data.voucher_preview.credit_total', 30800)
            ->assertJsonPath('data.stock_preview.will_create_stock', true);
    }

    public function test_preview_surfaces_totals_inconsistency(): void
    {
        $billId = $this->createDirectBill();

        DB::connection('company')->table('purchase_bills')
            ->where('id', $billId)
            ->update(['subtotal' => 999999, 'grand_total' => 999999]);

        $response = $this->authCompany()->getJson(
            '/api/company/purchase/purchase-bills/'.$billId.'/preview'
        );

        $response->assertOk()->assertJsonPath('data.status', 'BLOCKED');
        $this->assertContains(
            'bill_totals_inconsistent',
            collect($response->json('data.blockers'))->pluck('code')->all()
        );
    }

    public function test_preview_surfaces_grn_blockers(): void
    {
        $now = now();
        $company = DB::connection('company');

        $grnId = (int) $company->table('good_receipt_notes')->insertGetId([
            'grn_number' => 'GRN-1',
            'supplier_account_id' => $this->supplierAccountId,
            'received_by_user_id' => 1,
            'receipt_date' => '2025-01-10',
            'status' => 'draft',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $grnItemId = (int) $company->table('good_receipt_items')->insertGetId([
            'good_receipt_note_id' => $grnId,
            'item_id' => $this->itemId,
            'item_unit_id' => $this->itemUnitId,
            'quantity_received' => 10,
            'quantity_accepted' => 10,
            'quantity_rejected' => 0,
            'unit_cost' => 10000,
            'subtotal' => 100000,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $item = $this->directItem([
            'good_receipt_note_id' => $grnId,
            'good_receipt_item_id' => $grnItemId,
            'quantity' => 5,
        ]);

        $billId = (int) $this->authCompany()->postJson(
            '/api/company/purchase/purchase-bills',
            $this->billPayload([$item])
        )->assertCreated()->json('data.id');

        $blocked = $this->authCompany()->getJson(
            '/api/company/purchase/purchase-bills/'.$billId.'/preview'
        );
        $blocked->assertOk()->assertJsonPath('data.mode', 'bill_from_grn');
        $this->assertContains(
            'grn_stock_missing',
            collect($blocked->json('data.blockers'))->pluck('code')->all()
        );

        // Confirm the GRN and post its stock -> the bill now only trips the
        // quantity cap and the legacy-voucher blocker.
        $company->table('good_receipt_notes')->where('id', $grnId)->update(['status' => 'confirmed']);

        $company->table('stock_transactions')->insert([
            'transaction_number' => 'STX-GRN-1',
            'fiscal_year_id' => $this->fiscalYearId,
            'item_id' => $this->itemId,
            'item_unit_id' => $this->itemUnitId,
            'stock_transaction_type_id' => $company->table('stock_transaction_types')->where('code', 'purchase_in')->value('id'),
            'quantity' => 10,
            'unit_cost' => 10000,
            'quantity_in' => 10,
            'quantity_out' => 0,
            'balance_quantity' => 10,
            'reference_type' => 'good_receipt_note',
            'reference_id' => $grnId,
            'status' => 'confirmed',
            'transaction_date' => '2025-01-10',
            'created_by' => $this->managementUser->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $company->table('vouchers')->insert([
            'voucher_type_id' => $company->table('voucher_types')->where('code', 'PUR')->value('id'),
            'number' => 'LEGACY-GRN-1',
            'date' => '2025-01-10',
            'source_type' => 'good_receipt_note',
            'source_id' => $grnId,
            'is_locked' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Bump the billed quantity beyond the accepted quantity.
        DB::connection('company')->table('purchase_bill_items')
            ->where('purchase_bill_id', $billId)
            ->update(['quantity' => 15]);

        $response = $this->authCompany()->getJson(
            '/api/company/purchase/purchase-bills/'.$billId.'/preview'
        );

        $codes = collect($response->json('data.blockers'))->pluck('code')->all();

        $this->assertContains('bill_quantity_exceeds_grn_accepted_quantity', $codes);
        $this->assertContains('legacy_grn_voucher_exists', $codes);
    }

    public function test_post_creates_one_balanced_voucher_and_is_idempotent(): void
    {
        $billId = $this->createDirectBill();

        $first = $this->authCompany()->postJson(
            '/api/company/purchase/purchase-bills/'.$billId.'/post'
        );

        $first->assertOk()->assertJsonPath('data.message', 'Purchase bill posted.');
        $voucherId = $first->json('data.posting.voucher_id');
        $this->assertNotNull($voucherId);

        $voucher = DB::connection('company')->table('vouchers')->find($voucherId);
        $this->assertSame('purchase_bill', $voucher->source_type);
        $this->assertSame($billId, (int) $voucher->source_id);

        $details = DB::connection('company')->table('voucher_details')
            ->where('voucher_id', $voucherId)
            ->get();

        $debit = (int) $details->where('type', 'D')->sum('amount');
        $credit = (int) $details->where('type', 'C')->sum('amount');

        $this->assertSame($debit, $credit);
        $this->assertSame(30800, $debit);
        $this->assertCount(3, $details);

        $bill = PurchaseBill::query()->findOrFail($billId);
        $this->assertSame('posted', $bill->status);
        $this->assertNotNull($bill->posted_at);
        $this->assertSame(30800, (int) $bill->balance_amount);

        // Idempotent: a second post must not create another voucher.
        $second = $this->authCompany()->postJson(
            '/api/company/purchase/purchase-bills/'.$billId.'/post'
        );

        $second->assertOk()
            ->assertJsonPath('data.message', 'Purchase bill already posted.')
            ->assertJsonPath('data.posting.voucher_id', $voucherId);

        $this->assertSame(1, DB::connection('company')->table('vouchers')
            ->where('source_type', 'purchase_bill')->where('source_id', $billId)->count());
    }

    public function test_direct_bill_post_creates_stock_in(): void
    {
        $billId = $this->createDirectBill();

        $this->authCompany()->postJson(
            '/api/company/purchase/purchase-bills/'.$billId.'/post'
        )->assertOk();

        $transaction = StockTransaction::query()
            ->where('reference_type', 'purchase_bill')
            ->where('reference_id', $billId)
            ->firstOrFail();

        $this->assertSame('3.000', (string) $transaction->quantity_in);
        $this->assertSame(10000, (int) $transaction->unit_cost);

        $master = StockMaster::query()
            ->where('item_id', $this->itemId)
            ->where('item_unit_id', $this->itemUnitId)
            ->firstOrFail();

        $this->assertSame('3.000', (string) $master->current_quantity);
    }

    public function test_posted_bill_cannot_be_edited_or_cancelled(): void
    {
        $billId = $this->createDirectBill();

        $this->authCompany()->postJson(
            '/api/company/purchase/purchase-bills/'.$billId.'/post'
        )->assertOk();

        $this->authCompany()->putJson(
            '/api/company/purchase/purchase-bills/'.$billId,
            $this->billPayload([$this->directItem(['quantity' => 4])])
        )->assertStatus(409);

        $this->authCompany()->postJson(
            '/api/company/purchase/purchase-bills/'.$billId.'/cancel'
        )->assertStatus(409);

        $this->assertSame('posted', PurchaseBill::query()->findOrFail($billId)->status);
    }

    public function test_draft_bill_can_be_cancelled_and_destroyed(): void
    {
        $billId = $this->createDirectBill();

        $this->authCompany()->postJson(
            '/api/company/purchase/purchase-bills/'.$billId.'/cancel'
        )->assertOk()->assertJsonPath('data.status', 'cancelled');

        $this->authCompany()->deleteJson(
            '/api/company/purchase/purchase-bills/'.$billId
        )->assertNoContent();

        $this->assertDatabaseMissing('purchase_bills', ['id' => $billId], 'company');
    }

    public function test_grn_linked_bill_posts_voucher_only(): void
    {
        $now = now();
        $company = DB::connection('company');

        $grnId = (int) $company->table('good_receipt_notes')->insertGetId([
            'grn_number' => 'GRN-OK',
            'supplier_account_id' => $this->supplierAccountId,
            'received_by_user_id' => 1,
            'receipt_date' => '2025-01-10',
            'status' => 'confirmed',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $grnItemId = (int) $company->table('good_receipt_items')->insertGetId([
            'good_receipt_note_id' => $grnId,
            'item_id' => $this->itemId,
            'item_unit_id' => $this->itemUnitId,
            'quantity_received' => 10,
            'quantity_accepted' => 10,
            'quantity_rejected' => 0,
            'unit_cost' => 10000,
            'subtotal' => 100000,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $company->table('stock_transactions')->insert([
            'transaction_number' => 'STX-GRN-OK',
            'fiscal_year_id' => $this->fiscalYearId,
            'item_id' => $this->itemId,
            'item_unit_id' => $this->itemUnitId,
            'stock_transaction_type_id' => $company->table('stock_transaction_types')->where('code', 'purchase_in')->value('id'),
            'quantity' => 10,
            'unit_cost' => 10000,
            'quantity_in' => 10,
            'quantity_out' => 0,
            'balance_quantity' => 10,
            'reference_type' => 'good_receipt_note',
            'reference_id' => $grnId,
            'status' => 'confirmed',
            'transaction_date' => '2025-01-10',
            'created_by' => $this->managementUser->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $item = $this->directItem([
            'good_receipt_note_id' => $grnId,
            'good_receipt_item_id' => $grnItemId,
            'quantity' => 5,
        ]);

        $billId = (int) $this->authCompany()->postJson(
            '/api/company/purchase/purchase-bills',
            $this->billPayload([$item])
        )->assertCreated()->json('data.id');

        $this->authCompany()->getJson(
            '/api/company/purchase/purchase-bills/'.$billId.'/preview'
        )->assertOk()
            ->assertJsonPath('data.status', 'READY')
            ->assertJsonPath('data.mode', 'bill_from_grn')
            ->assertJsonPath('data.stock_preview.will_create_stock', false);

        $this->authCompany()->postJson(
            '/api/company/purchase/purchase-bills/'.$billId.'/post'
        )->assertOk();

        $this->assertSame(1, DB::connection('company')->table('vouchers')
            ->where('source_type', 'purchase_bill')->where('source_id', $billId)->count());
        $this->assertSame(0, DB::connection('company')->table('stock_transactions')
            ->where('reference_type', 'purchase_bill')->where('reference_id', $billId)->count());
    }

    public function test_returnable_lines_report_remaining_quantity(): void
    {
        $billId = $this->createDirectBill();

        $this->authCompany()->postJson(
            '/api/company/purchase/purchase-bills/'.$billId.'/post'
        )->assertOk();

        $response = $this->authCompany()->getJson(
            '/api/company/purchase/purchase-bills/'.$billId.'/returnable-lines'
        );

        $response->assertOk()
            ->assertJsonPath('data.0.quantity', 3)
            ->assertJsonPath('data.0.quantity_returned', 0)
            ->assertJsonPath('data.0.returnable_quantity', 3);
    }
}
