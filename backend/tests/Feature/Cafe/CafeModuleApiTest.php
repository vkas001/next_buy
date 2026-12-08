<?php

declare(strict_types=1);

namespace Tests\Feature\Cafe;

use Ibiz\Modules\Masters\Database\Seeders\NumberingTypeSeeder;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * Cafe / restaurant vertical (company tier). Exercises api/company/cafe/*:
 * table catalog CRUD, order lifecycle, and server-side total recomputation.
 */
class CafeModuleApiTest extends TenantTestCase
{
    use InteractsWithCafeCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installCafeModule();
        $this->grantCafePermissions();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);

        $this->withinCompany(fn () => (new NumberingTypeSeeder)->run());
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    private function seedTable(string $code = 'T1'): int
    {
        $response = $this->authCompany()->postJson('/api/company/cafe/tables', [
            'name' => 'Table '.$code,
            'code' => $code,
            'area' => 'Indoor',
            'seats' => 2,
        ]);
        $response->assertCreated();

        return (int) $response->json('data.id');
    }

    public function test_tables_catalog_crud_is_functional(): void
    {
        $id = $this->seedTable('C1');

        $this->authCompany()->getJson('/api/company/cafe/tables')
            ->assertOk()
            ->assertJsonFragment(['code' => 'C1']);

        $this->authCompany()->getJson('/api/company/cafe/tables/'.$id)
            ->assertOk()
            ->assertJsonFragment(['id' => $id, 'status' => 'free']);

        $this->authCompany()->putJson('/api/company/cafe/tables/'.$id, [
            'name' => 'Window 1',
            'code' => 'C1',
            'seats' => 4,
            'is_active' => true,
        ])->assertOk()->assertJsonFragment(['name' => 'Window 1', 'seats' => 4]);

        $this->authCompany()->deleteJson('/api/company/cafe/tables/'.$id)->assertOk();
    }

    public function test_order_lifecycle_recomputes_the_total_server_side(): void
    {
        $tableId = $this->seedTable('C1');

        $order = $this->authCompany()->postJson('/api/company/cafe/orders', [
            'table_id' => $tableId,
            'type' => 'dine_in',
        ]);
        $order->assertCreated()->assertJsonPath('data.status', 'open');
        $this->assertStringStartsWith('CO', (string) $order->json('data.order_no'));
        $orderId = (int) $order->json('data.id');

        $this->authCompany()->getJson('/api/company/cafe/tables/'.$tableId)
            ->assertOk()
            ->assertJsonPath('data.status', 'occupied');

        $itemId = $this->seedInventoryItem('CROISSANT');

        $this->authCompany()->postJson("/api/company/cafe/orders/{$orderId}/lines", [
            'description' => 'Latte',
            'quantity' => 3,
            'unit_price_minor' => 350,
        ])->assertCreated()->assertJsonPath('data.amount_minor', 1050);

        $this->authCompany()->postJson("/api/company/cafe/orders/{$orderId}/lines", [
            'item_id' => $itemId,
            'description' => 'Croissant',
            'quantity' => '2.500',
            'unit_price_minor' => 200,
        ])->assertCreated()
            ->assertJsonPath('data.amount_minor', 500)
            ->assertJsonPath('data.item_id', $itemId);

        $this->authCompany()->getJson("/api/company/cafe/orders/{$orderId}")
            ->assertOk()
            ->assertJsonPath('data.total_minor', 1550)
            ->assertJsonCount(2, 'data.lines');

        // The client-supplied total is ignored; the server recomputes it.
        $this->authCompany()->postJson("/api/company/cafe/orders/{$orderId}/complete", [
            'total_minor' => 1,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.total_minor', 1550);

        $this->authCompany()->getJson('/api/company/cafe/tables/'.$tableId)
            ->assertOk()
            ->assertJsonPath('data.status', 'free');
    }

    public function test_completing_an_order_posts_a_core_pos_sale(): void
    {
        $itemId = $this->seedInventoryItem('LATTE');

        $orderId = (int) $this->authCompany()->postJson('/api/company/cafe/orders', [
            'type' => 'takeaway',
        ])->json('data.id');

        $this->authCompany()->postJson("/api/company/cafe/orders/{$orderId}/lines", [
            'item_id' => $itemId,
            'description' => 'Latte',
            'quantity' => 2,
            'unit_price_minor' => 300,
        ])->assertCreated();

        $this->authCompany()->postJson("/api/company/cafe/orders/{$orderId}/complete")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');

        $company = DB::connection('company');
        $salesDocumentId = (int) $company->table('cafe_orders')->where('id', $orderId)->value('sales_document_id');

        $this->assertGreaterThan(0, $salesDocumentId, 'Completing the order did not link a core sale.');

        // The sale posted a balanced ledger voucher.
        $voucher = $company->table('vouchers')
            ->where('source_type', 'sales_document')
            ->where('source_id', $salesDocumentId)
            ->first();
        $this->assertNotNull($voucher, 'The cafe sale did not post a ledger voucher.');

        $debit = (int) $company->table('voucher_details')->where('voucher_id', $voucher->id)->where('type', 'D')->sum('amount');
        $credit = (int) $company->table('voucher_details')->where('voucher_id', $voucher->id)->where('type', 'C')->sum('amount');
        $this->assertSame($debit, $credit, 'The cafe sale voucher is not balanced.');

        // The customer-receivable debit equals the order total (2 × 300).
        $receivable = (int) $company->table('company_accounts')->where('code', 'SUNDRY_DEBTORS')->value('id');
        $receivableDebit = (int) $company->table('voucher_details')
            ->where('voucher_id', $voucher->id)
            ->where('company_account_id', $receivable)
            ->where('type', 'D')
            ->sum('amount');
        $this->assertSame(600, $receivableDebit);

        // Stock was deducted for the inventory item.
        $this->assertTrue(
            $company->table('stock_transactions')
                ->where('reference_type', 'sales_document')
                ->where('reference_id', $salesDocumentId)
                ->exists(),
            'The cafe sale did not deduct stock.',
        );
    }

    public function test_takeaway_order_without_a_table_is_allowed(): void
    {
        $order = $this->authCompany()->postJson('/api/company/cafe/orders', [
            'type' => 'takeaway',
        ]);

        $order->assertCreated()->assertJsonPath('data.table_id', null);
    }

    public function test_order_line_rejects_an_item_id_that_is_not_an_inventory_item(): void
    {
        $orderId = (int) $this->authCompany()->postJson('/api/company/cafe/orders', [
            'type' => 'takeaway',
        ])->json('data.id');

        $this->authCompany()->postJson("/api/company/cafe/orders/{$orderId}/lines", [
            'item_id' => 999999,
            'description' => 'Mystery pastry',
            'quantity' => 1,
            'unit_price_minor' => 250,
        ])->assertStatus(422)->assertJsonValidationErrors('item_id');
    }

    public function test_routes_are_registered_under_the_cafe_prefix(): void
    {
        $response = $this->getJson('/api/company/cafe/orders');

        $this->assertNotEquals(404, $response->getStatusCode());
    }
}
