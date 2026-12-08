<?php

declare(strict_types=1);

namespace Tests\Feature\Purchase;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use Ibiz\Modules\Accounting\Models\Account;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TenantTestCase;

/**
 * Good Receipt Note API — draft CRUD, confirm (stock-only) and cancel.
 *
 * The GRN tables live in the per-company database, so the test provisions a
 * real sqlite company database (the sqlite-compatible slice of the canonical
 * company migration set) and drives the routes through the full middleware
 * stack with the X-Company-ID header.
 */
class GoodReceiptNoteApiTest extends TenantTestCase
{
    use RefreshDatabase;

    /**
     * A company id that no other company-context test uses, so this test gets
     * its own sqlite company file (database/ibiz_test_c7711) and never races
     * with a sibling test process over the shared ibiz_test_c1 file.
     */
    private const COMPANY_ID = 7711;

    private int $itemId;

    private int $itemUnitId;

    private int $purchaseOrderId;

    private int $purchaseOrderItemId;

    private int $supplierAccountId;

    protected function setUp(): void
    {
        parent::setUp();

        // module.enabled:purchase gate.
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

        $this->withinTenant(function (): void {
            DB::table('companies')->insert([
                'id' => self::COMPANY_ID,
                'name' => 'GRN Test Company',
                'date_type' => 'AD',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->managementUser->companyAssignments()->create([
                'company_id' => self::COMPANY_ID,
                'role_id' => $this->managerRole->id,
            ]);

            $this->supplierAccountId = Account::create([
                'name' => 'Test Supplier',
                'default_balance_type' => 'C',
                'is_active' => true,
            ])->id;

            // The purchase module's canonical permission set (payloads/permissions.yaml).
            // The GRN routes gate on `good_receipt_note:*`.
            $permissions = [
                'good_receipt_note:view',
                'good_receipt_note:create',
                'good_receipt_note:edit',
                'good_receipt_note:delete',
                'good_receipt_note:confirm',
                'good_receipt_note:cancel',
            ];

            foreach ($permissions as $permission) {
                Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'api']);
            }

            $this->managementUser->givePermissionTo($permissions);
        });

        $this->provisionCompanyDatabase();

        $this->seedCompanyFixtures();
    }

    protected function tearDown(): void
    {
        DB::purge('company');
        config()->offsetUnset('database.connections.company');

        // Only this test's company file — never another test's shared c1 file.
        @unlink(database_path('ibiz_test_c'.self::COMPANY_ID));
        @unlink(database_path('ibiz_test_c'.self::COMPANY_ID.'-journal'));

        parent::tearDown();
    }

    public function test_partial_receipt_updates_po_quantity_received_and_status(): void
    {
        $grnId = $this->createGrn(['quantity_received' => 4, 'quantity_accepted' => 4]);

        $this->authCompany()->getJson("/api/company/purchase/good-receipt-notes/{$grnId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.supplier_id', $this->supplierAccountId);

        $this->authCompany()->postJson("/api/company/purchase/good-receipt-notes/{$grnId}/confirm")
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed');

        $this->assertSame(4.0, $this->poItemReceived());
        $this->assertSame('partially_received', $this->poStatus());
        $this->assertSame(4.0, $this->stockQuantity());
    }

    public function test_accepted_rejected_split_posts_only_accepted_stock(): void
    {
        $grnId = $this->createGrn([
            'quantity_received' => 10,
            'quantity_accepted' => 8,
            'quantity_rejected' => 2,
            'rejection_reason' => 'damaged',
        ]);

        $this->authCompany()->postJson("/api/company/purchase/good-receipt-notes/{$grnId}/confirm")
            ->assertOk();

        $this->assertSame(8.0, $this->stockQuantity());
        $this->assertSame(8.0, $this->poItemReceived());

        $line = DB::connection('company')->table('good_receipt_items')
            ->where('good_receipt_note_id', $grnId)->first();

        $this->assertSame(2.0, (float) $line->quantity_rejected);
        $this->assertSame('damaged', $line->rejection_reason);
        // Accepted (8) × unit_cost (100) → subtotal in minor units.
        $this->assertSame(800, (int) $line->subtotal);
    }

    public function test_over_receive_is_blocked(): void
    {
        // The PO line orders 10; receiving 11 must be blocked.
        $grnId = $this->createGrn(['quantity_received' => 11, 'quantity_accepted' => 11]);

        $response = $this->authCompany()->postJson("/api/company/purchase/good-receipt-notes/{$grnId}/confirm");

        $response->assertStatus(422);
        $this->assertStringContainsString(
            'bill_quantity_exceeds_grn_accepted_quantity',
            (string) $response->json('message')
        );

        $this->assertSame(0.0, $this->poItemReceived());
        $this->assertSame(0, $this->stockTransactionCount());
        $this->assertSame('draft', $this->grnStatus($grnId));
    }

    public function test_confirm_posts_exactly_one_stock_in_per_accepted_line(): void
    {
        $grnId = $this->createGrn(['quantity_received' => 4, 'quantity_accepted' => 4]);

        $this->authCompany()->postJson("/api/company/purchase/good-receipt-notes/{$grnId}/confirm")
            ->assertOk();

        $this->assertSame(1, $this->stockTransactionCount());
        $this->assertSame('purchase_in', $this->firstStockTypeCode());
    }

    public function test_double_confirm_does_not_double_post(): void
    {
        $grnId = $this->createGrn(['quantity_received' => 4, 'quantity_accepted' => 4]);

        $this->authCompany()->postJson("/api/company/purchase/good-receipt-notes/{$grnId}/confirm")
            ->assertOk();
        $this->authCompany()->postJson("/api/company/purchase/good-receipt-notes/{$grnId}/confirm")
            ->assertOk();

        $this->assertSame(1, $this->stockTransactionCount());
        $this->assertSame(4.0, $this->stockQuantity());
        $this->assertSame(4.0, $this->poItemReceived());
    }

    public function test_cancel_after_confirm_reverses_stock(): void
    {
        $grnId = $this->createGrn(['quantity_received' => 4, 'quantity_accepted' => 4]);

        $this->authCompany()->postJson("/api/company/purchase/good-receipt-notes/{$grnId}/confirm")
            ->assertOk();
        $this->authCompany()->postJson("/api/company/purchase/good-receipt-notes/{$grnId}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertSame(0.0, $this->stockQuantity());
        $this->assertSame(0.0, $this->poItemReceived());
        $this->assertSame('submitted', $this->poStatus());
        $this->assertSame(2, $this->stockTransactionCount());
        $this->assertSame('reverse_purchase_in', $this->latestStockTypeCode());
    }

    public function test_pre_confirm_cancel_has_no_stock_effect(): void
    {
        $grnId = $this->createGrn(['quantity_received' => 4, 'quantity_accepted' => 4]);

        $this->authCompany()->postJson("/api/company/purchase/good-receipt-notes/{$grnId}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertSame(0, $this->stockTransactionCount());
        $this->assertSame(0.0, $this->poItemReceived());
        $this->assertSame('submitted', $this->poStatus());
    }

    /**
     * @param  array<string, mixed>  $itemOverrides
     */
    private function createGrn(array $itemOverrides = []): int
    {
        $payload = [
            'purchase_order_id' => $this->purchaseOrderId,
            'supplier_account_id' => $this->supplierAccountId,
            'receipt_date' => now()->toDateString(),
            'items' => [
                array_merge([
                    'purchase_order_item_id' => $this->purchaseOrderItemId,
                    'item_id' => $this->itemId,
                    'item_unit_id' => $this->itemUnitId,
                    'unit_cost' => 100,
                ], $itemOverrides),
            ],
        ];

        $response = $this->authCompany()->postJson('/api/company/purchase/good-receipt-notes', $payload);

        $response->assertCreated();

        return (int) $response->json('data.id');
    }

    private function authCompany(): static
    {
        return $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) self::COMPANY_ID);
    }

    private function provisionCompanyDatabase(): void
    {
        $dbPath = database_path('ibiz_test_c'.self::COMPANY_ID);

        // Fresh file every test — the fixture is rebuilt from scratch.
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

        // sqlite-compatible slice of the company migration set: the purchase
        // tables plus every reference/operational table they declare FKs to.
        $paths = [
            database_path('migrations/tenant/00_foundation'),
            database_path('migrations/tenant/01_company'),
            base_path('packages/modules/masters/database/migrations/company'),
            base_path('packages/modules/accounting/database/migrations/company'),
            base_path('packages/modules/inventory/database/migrations/company'),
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

    private function seedCompanyFixtures(): void
    {
        $company = DB::connection('company');

        $itemTypeId = $company->table('item_types')->insertGetId([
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

        $this->itemId = (int) $company->table('items')->insertGetId([
            'name' => 'Widget',
            'slug' => 'widget',
            'code' => 'WID-1',
            'item_type_id' => $itemTypeId,
            'track_inventory' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->itemUnitId = (int) $company->table('item_units')->insertGetId([
            'item_id' => $this->itemId,
            'name' => 'Piece',
            'short_name' => 'pc',
            'conversion_factor' => 1,
            'is_main' => true,
            'is_active' => true,
            'category' => 'count',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->purchaseOrderId = (int) $company->table('purchase_orders')->insertGetId([
            'po_number' => 'PO-TEST-1',
            'supplier_account_id' => $this->supplierAccountId,
            'created_by_user_id' => $this->managementUser->id,
            'order_date' => now()->toDateString(),
            'status' => 'submitted',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->purchaseOrderItemId = (int) $company->table('purchase_order_items')->insertGetId([
            'purchase_order_id' => $this->purchaseOrderId,
            'item_id' => $this->itemId,
            'item_unit_id' => $this->itemUnitId,
            'quantity_ordered' => 10,
            'quantity_received' => 0,
            'unit_cost' => 100,
            'subtotal' => 1000,
            'total_amount' => 1000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function poItemReceived(): float
    {
        return (float) DB::connection('company')->table('purchase_order_items')
            ->where('id', $this->purchaseOrderItemId)->value('quantity_received');
    }

    private function poStatus(): string
    {
        return (string) DB::connection('company')->table('purchase_orders')
            ->where('id', $this->purchaseOrderId)->value('status');
    }

    private function stockQuantity(): float
    {
        return (float) DB::connection('company')->table('stock_masters')
            ->where('item_id', $this->itemId)->sum('current_quantity');
    }

    private function stockTransactionCount(): int
    {
        return DB::connection('company')->table('stock_transactions')
            ->where('reference_type', 'good_receipt_note')
            ->orWhere('reference_type', 'good_receipt_note_reversal')
            ->count();
    }

    private function firstStockTypeCode(): string
    {
        return (string) DB::connection('company')->table('stock_transactions')
            ->join('stock_transaction_types', 'stock_transaction_types.id', '=', 'stock_transactions.stock_transaction_type_id')
            ->orderBy('stock_transactions.id')
            ->value('stock_transaction_types.code');
    }

    private function latestStockTypeCode(): string
    {
        return (string) DB::connection('company')->table('stock_transactions')
            ->join('stock_transaction_types', 'stock_transaction_types.id', '=', 'stock_transactions.stock_transaction_type_id')
            ->orderByDesc('stock_transactions.id')
            ->value('stock_transaction_types.code');
    }

    private function grnStatus(int $grnId): string
    {
        return (string) DB::connection('company')->table('good_receipt_notes')
            ->where('id', $grnId)->value('status');
    }
}
