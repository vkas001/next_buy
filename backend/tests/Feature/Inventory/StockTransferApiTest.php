<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TenantTestCase;

/**
 * Inter-branch transfers post a mirrored transfer_out/transfer_in pair through
 * the stock conduit, and cancel reverses them.
 */
class StockTransferApiTest extends TenantTestCase
{
    use InteractsWithInventoryCompany;

    /** @var array<string, int> */
    private array $fixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installInventoryModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
        $this->fixtures = $this->seedInventoryFixtures();
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_post_moves_stock_between_branches(): void
    {
        $this->seedStockAtFromBranch(100);

        $transfer = $this->createTransfer(30)->assertStatus(201)->json('data');

        $this->authCompany()
            ->postJson('/api/company/inventory/stock-transfers/'.$transfer['id'].'/post')
            ->assertOk()
            ->assertJsonPath('data.status', 'posted');

        $this->assertSame(70.0, $this->currentQuantity($this->fixtures['from_branch_id']));
        $this->assertSame(30.0, $this->currentQuantity($this->fixtures['to_branch_id']));

        $codes = DB::connection('company')->table('stock_transactions as st')
            ->join('stock_transaction_types as t', 't.id', '=', 'st.stock_transaction_type_id')
            ->where('st.reference_type', 'stock_transfer')
            ->orderBy('st.id')
            ->pluck('t.code')
            ->all();

        $this->assertSame(['transfer_out', 'transfer_in'], $codes);
    }

    public function test_post_beyond_available_stock_is_blocked(): void
    {
        $this->seedStockAtFromBranch(10);

        $transfer = $this->createTransfer(50)->assertStatus(201)->json('data');

        $this->authCompany()
            ->postJson('/api/company/inventory/stock-transfers/'.$transfer['id'].'/post')
            ->assertStatus(422);

        $this->assertSame('draft', DB::connection('company')->table('stock_transfers')
            ->where('id', $transfer['id'])->value('status'));
        $this->assertSame(10.0, $this->currentQuantity($this->fixtures['from_branch_id']));
    }

    public function test_cancel_posted_transfer_reverses_stock(): void
    {
        $this->seedStockAtFromBranch(100);

        $transfer = $this->createTransfer(30)->assertStatus(201)->json('data');

        $this->authCompany()
            ->postJson('/api/company/inventory/stock-transfers/'.$transfer['id'].'/post')
            ->assertOk();

        $this->authCompany()
            ->postJson('/api/company/inventory/stock-transfers/'.$transfer['id'].'/cancel', [
                'cancellation_reason' => 'Wrong branch',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertSame(100.0, $this->currentQuantity($this->fixtures['from_branch_id']));
        $this->assertSame(0.0, $this->currentQuantity($this->fixtures['to_branch_id']));
    }

    public function test_cancel_draft_has_no_stock_effect(): void
    {
        $this->seedStockAtFromBranch(100);

        $transfer = $this->createTransfer(30)->assertStatus(201)->json('data');

        $this->authCompany()
            ->postJson('/api/company/inventory/stock-transfers/'.$transfer['id'].'/cancel')
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertSame(100.0, $this->currentQuantity($this->fixtures['from_branch_id']));
    }

    private function createTransfer(float $quantity): TestResponse
    {
        return $this->authCompany()->postJson('/api/company/inventory/stock-transfers', [
            'fiscal_year_id' => $this->fixtures['fiscal_year_id'],
            'from_branch_id' => $this->fixtures['from_branch_id'],
            'to_branch_id' => $this->fixtures['to_branch_id'],
            'transfer_date_en' => '2024-08-01',
            'items' => [
                [
                    'item_id' => $this->fixtures['item_id'],
                    'item_unit_id' => $this->fixtures['item_unit_id'],
                    'quantity' => $quantity,
                    'rate' => 250,
                ],
            ],
        ]);
    }

    private function seedStockAtFromBranch(float $quantity): void
    {
        $this->authCompany()->postJson('/api/company/inventory/opening-stocks', [
            'branch_id' => $this->fixtures['from_branch_id'],
            'item_id' => $this->fixtures['item_id'],
            'item_unit_id' => $this->fixtures['item_unit_id'],
            'quantity' => $quantity,
            'unit_cost' => 250,
            'fiscal_year_id' => $this->fixtures['fiscal_year_id'],
        ])->assertStatus(201);
    }

    private function currentQuantity(int $branchId): float
    {
        return (float) DB::connection('company')->table('stock_masters')
            ->where('branch_id', $branchId)
            ->where('item_id', $this->fixtures['item_id'])
            ->where('item_unit_id', $this->fixtures['item_unit_id'])
            ->value('current_quantity');
    }
}
