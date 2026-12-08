<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * Opening stock must flow through the single stock conduit (R3): the entry
 * posts an `opening` movement, updates the stock master, and locks itself.
 */
class OpeningStockApiTest extends TenantTestCase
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

    public function test_store_posts_opening_movement_and_locks_entry(): void
    {
        $response = $this->authCompany()->postJson('/api/company/inventory/opening-stocks', [
            'branch_id' => $this->fixtures['from_branch_id'],
            'item_id' => $this->fixtures['item_id'],
            'item_unit_id' => $this->fixtures['item_unit_id'],
            'quantity' => 100,
            'unit_cost' => 250,
            'fiscal_year_id' => $this->fixtures['fiscal_year_id'],
        ])->assertStatus(201);

        $response->assertJsonPath('data.is_locked', true);

        $master = DB::connection('company')->table('stock_masters')
            ->where('item_id', $this->fixtures['item_id'])
            ->where('branch_id', $this->fixtures['from_branch_id'])
            ->first();

        $this->assertNotNull($master, 'Opening stock must create a stock master.');
        $this->assertEquals(100, (float) $master->current_quantity);
        $this->assertEquals(250, (int) $master->average_cost);

        $movement = DB::connection('company')->table('stock_transactions as st')
            ->join('stock_transaction_types as t', 't.id', '=', 'st.stock_transaction_type_id')
            ->where('st.reference_type', 'opening_stock')
            ->first();

        $this->assertNotNull($movement, 'Opening stock must post an opening movement.');
        $this->assertSame('opening', $movement->code);
        $this->assertEquals(100, (float) $movement->quantity_in);
    }

    public function test_opening_in_a_non_main_unit_normalizes_to_main_unit(): void
    {
        $boxUnitId = (int) DB::connection('company')->table('item_units')->insertGetId([
            'item_id' => $this->fixtures['item_id'],
            'name' => 'Box',
            'short_name' => 'box',
            'conversion_factor' => 12,
            'is_main' => false,
            'is_active' => true,
            'category' => 'count',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->authCompany()->postJson('/api/company/inventory/opening-stocks', [
            'branch_id' => $this->fixtures['from_branch_id'],
            'item_id' => $this->fixtures['item_id'],
            'item_unit_id' => $boxUnitId,
            'quantity' => 2,
            'unit_cost' => 1200,
            'fiscal_year_id' => $this->fixtures['fiscal_year_id'],
        ])->assertStatus(201);

        $master = DB::connection('company')->table('stock_masters')
            ->where('item_id', $this->fixtures['item_id'])
            ->where('branch_id', $this->fixtures['from_branch_id'])
            ->first();

        $this->assertNotNull($master);
        $this->assertEquals(24, (float) $master->current_quantity, '2 boxes x 12 must normalize to 24 main units.');
        $this->assertEquals(100, (int) $master->average_cost, '1200 per box / 12 must be 100 per main unit.');

        $movement = DB::connection('company')->table('stock_transactions')->latest('id')->first();
        $this->assertEquals(24, (float) $movement->quantity);
        $this->assertEquals(2, (float) $movement->quantity_in_unit, 'Entered quantity is retained for audit.');
        $this->assertEquals($boxUnitId, (int) $movement->item_unit_id, 'Entered unit is retained for audit.');
        $this->assertEquals(100, (int) $movement->unit_cost);
    }

    public function test_posted_opening_stock_is_immutable(): void
    {
        $entry = $this->authCompany()->postJson('/api/company/inventory/opening-stocks', [
            'branch_id' => $this->fixtures['from_branch_id'],
            'item_id' => $this->fixtures['item_id'],
            'item_unit_id' => $this->fixtures['item_unit_id'],
            'quantity' => 40,
            'unit_cost' => 100,
            'fiscal_year_id' => $this->fixtures['fiscal_year_id'],
        ])->assertStatus(201)->json('data');

        $this->authCompany()->putJson('/api/company/inventory/opening-stocks/'.$entry['id'], [
            'item_id' => $this->fixtures['item_id'],
            'item_unit_id' => $this->fixtures['item_unit_id'],
            'quantity' => 999,
        ])->assertStatus(409);

        $this->authCompany()->deleteJson('/api/company/inventory/opening-stocks/'.$entry['id'])
            ->assertStatus(409);

        $this->assertEquals(40, (float) DB::connection('company')->table('opening_stocks')
            ->where('id', $entry['id'])->value('quantity'));
    }
}
