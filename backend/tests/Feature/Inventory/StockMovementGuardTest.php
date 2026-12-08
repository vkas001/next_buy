<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * Stock conduit guards: negative-stock blocking (company setting) and opt-in
 * idempotency for replayed movements.
 */
class StockMovementGuardTest extends TenantTestCase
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

    public function test_outbound_beyond_stock_is_blocked_by_default(): void
    {
        $this->authCompany()->postJson('/api/company/inventory/stock-movements', [
            'item_id' => $this->fixtures['item_id'],
            'item_unit_id' => $this->fixtures['item_unit_id'],
            'branch_id' => $this->fixtures['from_branch_id'],
            'type_code' => 'adjustment_down',
            'quantity' => 5,
            'reference_type' => 'test',
            'reference_id' => 1,
        ])->assertStatus(422);

        $this->assertSame(0, DB::connection('company')->table('stock_transactions')->count());
        $this->assertSame(0, DB::connection('company')->table('stock_masters')->count());
    }

    public function test_outbound_allowed_when_company_setting_enabled(): void
    {
        DB::connection('company')->table('company_settings')->insert([
            'allow_negative_stock' => true,
            'costing_method' => 'weighted_average',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->authCompany()->postJson('/api/company/inventory/stock-movements', [
            'item_id' => $this->fixtures['item_id'],
            'item_unit_id' => $this->fixtures['item_unit_id'],
            'branch_id' => $this->fixtures['from_branch_id'],
            'type_code' => 'adjustment_down',
            'quantity' => 5,
            'reference_type' => 'test',
            'reference_id' => 1,
        ])->assertStatus(201);

        $master = DB::connection('company')->table('stock_masters')
            ->where('branch_id', $this->fixtures['from_branch_id'])
            ->where('item_id', $this->fixtures['item_id'])
            ->first();

        $this->assertNotNull($master);
        $this->assertEquals(-5, (float) $master->current_quantity);
    }

    public function test_idempotency_key_prevents_double_post(): void
    {
        $payload = [
            'item_id' => $this->fixtures['item_id'],
            'item_unit_id' => $this->fixtures['item_unit_id'],
            'branch_id' => $this->fixtures['from_branch_id'],
            'type_code' => 'adjustment_up',
            'quantity' => 7,
            'unit_cost' => 100,
            'reference_type' => 'test',
            'reference_id' => 1,
            'idempotency_key' => 'op-key-1',
        ];

        $first = $this->authCompany()->postJson('/api/company/inventory/stock-movements', $payload)
            ->assertStatus(201)->json('data.id');

        $second = $this->authCompany()->postJson('/api/company/inventory/stock-movements', $payload)
            ->assertStatus(201)->json('data.id');

        $this->assertSame($first, $second);
        $this->assertSame(1, DB::connection('company')->table('stock_transactions')->count());

        $this->assertEquals(7.0, (float) DB::connection('company')->table('stock_masters')
            ->where('branch_id', $this->fixtures['from_branch_id'])
            ->where('item_id', $this->fixtures['item_id'])
            ->value('current_quantity'));
    }
}
