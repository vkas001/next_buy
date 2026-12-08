<?php

declare(strict_types=1);

namespace Tests\Feature\Purchase;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * S4 — auto-reorder → PO proposal (generated from the item reorder point and
 * converted to a draft PO).
 */
class PurchaseReorderProposalApiTest extends TenantTestCase
{
    use ProvisionsPurchaseCompanyDatabase;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->purchaseCompanyId = 7713;

        $this->bootPurchaseCompany([
            'purchase_proposal:view',
            'purchase_proposal:generate',
            'purchase_proposal:convert',
            'purchase_order:view',
        ]);

        $this->seedLowStock();
    }

    protected function tearDown(): void
    {
        $this->cleanupPurchaseCompany();

        parent::tearDown();
    }

    public function test_generate_creates_a_proposal_from_low_stock(): void
    {
        $this->authCompany()->postJson('/api/company/purchase/purchase-proposals/generate')
            ->assertOk()
            ->assertJsonPath('data.0.item_id', $this->purchaseItemId)
            ->assertJsonPath('data.0.available_quantity', 3)
            ->assertJsonPath('data.0.suggested_quantity', 17)
            ->assertJsonPath('data.0.status', 'open');

        $this->assertSame(1, $this->openProposalCount());
    }

    public function test_regenerating_replaces_open_proposals(): void
    {
        $this->authCompany()->postJson('/api/company/purchase/purchase-proposals/generate')->assertOk();
        $this->authCompany()->postJson('/api/company/purchase/purchase-proposals/generate')->assertOk();

        $this->assertSame(1, $this->openProposalCount());
    }

    public function test_convert_creates_a_draft_purchase_order(): void
    {
        $generate = $this->authCompany()->postJson('/api/company/purchase/purchase-proposals/generate');
        $generate->assertOk();

        $proposalId = (int) $generate->json('data.0.id');

        $this->authCompany()->postJson("/api/company/purchase/purchase-proposals/{$proposalId}/convert", [
            'supplier_account_id' => $this->purchaseSupplierAccountId,
            'order_date' => now()->toDateString(),
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'converted');

        $order = DB::connection('company')->table('purchase_orders')->orderByDesc('id')->first();
        $this->assertNotNull($order);
        $this->assertSame('draft', $order->status);

        $line = DB::connection('company')->table('purchase_order_items')
            ->where('purchase_order_id', $order->id)->first();
        $this->assertNotNull($line);
        $this->assertSame(17.0, (float) $line->quantity_ordered);
    }

    private function seedLowStock(): void
    {
        DB::connection('company')->table('stock_masters')->insert([
            'branch_id' => null,
            'item_id' => $this->purchaseItemId,
            'item_variant_id' => null,
            'item_unit_id' => $this->purchaseItemUnitId,
            'current_quantity' => 3,
            'available_quantity' => 3,
            'unit_quantity' => 3,
            'average_cost' => 100,
            'last_purchase_cost' => 100,
            'reorder_level' => 10,
            'maximum_stock_level' => 20,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function openProposalCount(): int
    {
        return DB::connection('company')->table('purchase_proposals')->where('status', 'open')->count();
    }
}
