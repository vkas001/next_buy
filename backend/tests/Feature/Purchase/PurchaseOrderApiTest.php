<?php

declare(strict_types=1);

namespace Tests\Feature\Purchase;

use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * Purchase order API (company tier) under
 * api/company/purchase/purchase-orders.
 *
 * Covers server-authoritative total computation (client totals ignored),
 * status-only submit (no stock/voucher), cancel rules, and the
 * receivable/returnable line projections.
 */
class PurchaseOrderApiTest extends TenantTestCase
{
    use InteractsWithPurchaseCompany;

    /** @var array<string, int> */
    private array $fixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installPurchaseModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
        $this->fixtures = $this->seedPurchaseFixtures();
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_creation_recomputes_totals_ignoring_client_values(): void
    {
        $payload = $this->orderPayload();
        // Client-supplied totals must never be trusted (skill D6).
        $payload['subtotal'] = 999999;
        $payload['tax_amount'] = 999999;
        $payload['discount_amount'] = 999999;
        $payload['total_amount'] = 999999;

        $response = $this->authCompany()
            ->postJson('/api/company/purchase/purchase-orders', $payload)
            ->assertCreated();

        // 3×1000 + 2×2000 = 7000; tax 100; discount 50; total 7050.
        $response->assertJsonPath('data.subtotal', 7000);
        $response->assertJsonPath('data.tax_amount', 100);
        $response->assertJsonPath('data.discount_amount', 50);
        $response->assertJsonPath('data.total_amount', 7050);
        $this->assertNotEmpty($response->json('data.po_number'));

        $items = $response->json('data.items');
        $this->assertSame(3000, $items[0]['subtotal']);
        $this->assertSame(3100, $items[0]['total_amount']);
        $this->assertSame(4000, $items[1]['subtotal']);
        $this->assertSame(3950, $items[1]['total_amount']);
    }

    public function test_submit_is_status_only(): void
    {
        $order = $this->createOrder();

        $response = $this->authCompany()
            ->postJson('/api/company/purchase/purchase-orders/'.$order['id'].'/submit');

        $response->assertOk()->assertJsonPath('data.status', 'submitted');

        // Status-only: never posts stock or a voucher (design §3.1).
        $company = DB::connection('company');
        $this->assertSame(0, $company->table('stock_transactions')->count());
        $this->assertSame(0, $company->table('vouchers')->count());
        $this->assertSame(
            0.0,
            (float) $company->table('purchase_order_items')
                ->where('purchase_order_id', $order['id'])
                ->sum('quantity_received')
        );

        // A second submit is rejected.
        $this->authCompany()
            ->postJson('/api/company/purchase/purchase-orders/'.$order['id'].'/submit')
            ->assertStatus(422);
    }

    public function test_cancel_transitions_and_receipt_guard(): void
    {
        $order = $this->createOrder();
        $this->authCompany()
            ->postJson('/api/company/purchase/purchase-orders/'.$order['id'].'/submit')
            ->assertOk();

        $this->authCompany()
            ->postJson('/api/company/purchase/purchase-orders/'.$order['id'].'/cancel')
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        // Cannot cancel once any quantity has been received.
        $received = $this->createOrder();
        DB::connection('company')
            ->table('purchase_order_items')
            ->where('purchase_order_id', $received['id'])
            ->update(['quantity_received' => 1]);

        $this->authCompany()
            ->postJson('/api/company/purchase/purchase-orders/'.$received['id'].'/cancel')
            ->assertStatus(422);
    }

    public function test_destroy_is_allowed_only_for_draft(): void
    {
        $draft = $this->createOrder();
        $this->authCompany()
            ->deleteJson('/api/company/purchase/purchase-orders/'.$draft['id'])
            ->assertNoContent();

        $submitted = $this->createOrder();
        $this->authCompany()
            ->postJson('/api/company/purchase/purchase-orders/'.$submitted['id'].'/submit')
            ->assertOk();

        $this->authCompany()
            ->deleteJson('/api/company/purchase/purchase-orders/'.$submitted['id'])
            ->assertStatus(422);
    }

    public function test_receivable_lines_return_remaining_quantities(): void
    {
        $order = $this->createOrder();
        $lines = DB::connection('company')
            ->table('purchase_order_items')
            ->where('purchase_order_id', $order['id'])
            ->orderBy('id')
            ->get();

        // First line ordered 3, received 2 -> remaining 1.
        DB::connection('company')
            ->table('purchase_order_items')
            ->where('id', $lines[0]->id)
            ->update(['quantity_received' => 2]);

        $response = $this->authCompany()
            ->getJson('/api/company/purchase/purchase-orders/'.$order['id'].'/receivable-lines')
            ->assertOk();

        $data = $response->json('data');
        $this->assertCount(2, $data);
        $this->assertSame(1.0, (float) $data[0]['remaining']);
        $this->assertSame(2.0, (float) $data[1]['remaining']);
    }

    public function test_returnable_lines_include_only_received_lines(): void
    {
        $order = $this->createOrder();
        $lines = DB::connection('company')
            ->table('purchase_order_items')
            ->where('purchase_order_id', $order['id'])
            ->orderBy('id')
            ->get();

        DB::connection('company')
            ->table('purchase_order_items')
            ->where('id', $lines[0]->id)
            ->update(['quantity_received' => 2]);

        $response = $this->authCompany()
            ->getJson('/api/company/purchase/purchase-orders/'.$order['id'].'/returnable-lines')
            ->assertOk();

        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertSame((int) $lines[0]->id, $data[0]['id']);
        $this->assertSame(2.0, (float) $data[0]['quantity_received']);
        $this->assertIsArray($data[0]['item']);
        $this->assertIsArray($data[0]['item_unit']);
    }

    /**
     * @return array<string, mixed>
     */
    private function orderPayload(array $overrides = []): array
    {
        return array_merge([
            'branch_id' => $this->fixtures['branch_id'],
            'purchase_type_id' => $this->fixtures['purchase_type_id'],
            'supplier_account_id' => $this->fixtures['account_id'],
            'order_date' => now()->toDateString(),
            'shipping_cost' => 0,
            'items' => [
                [
                    'item_id' => $this->fixtures['item_id'],
                    'item_unit_id' => $this->fixtures['item_unit_id'],
                    'quantity_ordered' => 3,
                    'unit_cost' => 1000,
                    'tax_amount' => 100,
                    'discount_amount' => 0,
                ],
                [
                    'item_id' => $this->fixtures['item_id'],
                    'item_unit_id' => $this->fixtures['item_unit_id'],
                    'quantity_ordered' => 2,
                    'unit_cost' => 2000,
                    'tax_amount' => 0,
                    'discount_amount' => 50,
                ],
            ],
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    private function createOrder(array $overrides = []): array
    {
        return $this->authCompany()
            ->postJson('/api/company/purchase/purchase-orders', $this->orderPayload($overrides))
            ->assertCreated()
            ->json('data');
    }

    /**
     * Seed the minimum reference data the purchase order needs: a supplier
     * ledger account (tenant tier) plus a branch, item type, item, item unit
     * and purchase type (company tier).
     *
     * @return array<string, int>
     */
    private function seedPurchaseFixtures(): array
    {
        $ids = [];

        $this->withinTenant(function () use (&$ids): void {
            $ids['account_id'] = (int) DB::table('accounts')->insertGetId([
                'name' => 'Test Supplier',
                'code' => 'SUP-001',
                'default_balance_type' => 'C',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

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

            $ids['purchase_type_id'] = (int) $company->table('purchase_types')->insertGetId([
                'name' => 'Local Goods',
                'code' => 'LOC_GOODS',
                'purchase_nature' => 'local_goods',
                'tax_mode' => 'taxable',
                'inventory_effect' => true,
                'accounting_effect' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return $ids;
    }
}
