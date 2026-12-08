<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TenantTestCase;

/**
 * Batch lifecycle (audit HIGH-2): inbound creates a batch, outbound depletes
 * it FIFO-by-expiry (or an explicitly chosen batch), and blocked/expired
 * batches are refused.
 */
class StockBatchApiTest extends TenantTestCase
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

        // Make the seeded item type batch-tracked.
        DB::connection('company')->table('item_types')
            ->where('id', $this->fixtures['item_type_id'])
            ->update(['has_batches' => true]);
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_inbound_creates_a_batch_and_links_the_movement(): void
    {
        $this->receiveBatch('B-100', 10, '2026-12-31');

        $batch = DB::connection('company')->table('stock_batches')
            ->where('item_id', $this->fixtures['item_id'])
            ->where('batch_number', 'B-100')
            ->first();

        $this->assertNotNull($batch);
        $this->assertSame(10.0, (float) $batch->current_quantity);
        $this->assertSame('active', $batch->status);
        $this->assertSame($this->fixtures['from_branch_id'], (int) $batch->branch_id);

        $movement = DB::connection('company')->table('stock_transactions')->latest('id')->first();
        $this->assertSame((int) $batch->id, (int) $movement->stock_batch_id);
    }

    public function test_outbound_depletes_fifo_by_expiry(): void
    {
        $this->receiveBatch('B-LATE', 10, '2027-12-31');
        $this->receiveBatch('B-EARLY', 10, '2027-06-30');

        $this->issueFromStock(12)->assertStatus(201);

        $early = $this->batch('B-EARLY');
        $late = $this->batch('B-LATE');

        $this->assertSame(0.0, (float) $early->current_quantity, 'Earliest-expiry batch depletes first.');
        $this->assertSame('depleted', $early->status);
        $this->assertSame(8.0, (float) $late->current_quantity);
    }

    public function test_blocked_batch_cannot_be_issued(): void
    {
        $this->receiveBatch('B-BLOCK', 5, '2026-12-31');

        $batch = $this->batch('B-BLOCK');
        DB::connection('company')->table('stock_batches')->where('id', $batch->id)->update(['status' => 'blocked']);

        $this->issueFromStock(1, (int) $batch->id)->assertStatus(422);

        $this->assertSame(5.0, (float) $this->batch('B-BLOCK')->current_quantity);
    }

    public function test_expired_batch_cannot_be_issued(): void
    {
        $this->receiveBatch('B-EXP', 5, '2020-01-01');

        $batch = $this->batch('B-EXP');

        $this->issueFromStock(1, (int) $batch->id)->assertStatus(422);

        $this->assertSame(5.0, (float) $this->batch('B-EXP')->current_quantity);
    }

    public function test_fifo_costing_uses_oldest_batch_layer_cost(): void
    {
        DB::connection('company')->table('company_settings')->insert([
            'allow_negative_stock' => false,
            'costing_method' => 'fifo',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->receiveBatch('B-OLD', 10, '2027-06-30', 100);
        $this->receiveBatch('B-NEW', 10, '2027-12-31', 200);

        $this->issueFromStock(12)->assertStatus(201);

        $out = DB::connection('company')->table('stock_transactions')
            ->where('quantity_out', '>', 0)
            ->latest('id')
            ->first();

        // Consumed 10@100 + 2@200 = 1400 over 12 units → 117 (rounded).
        $this->assertSame(117, (int) $out->unit_cost);

        // Remaining 8 units are all from B-NEW → remaining-layer average 200.
        $master = DB::connection('company')->table('stock_masters')
            ->where('item_id', $this->fixtures['item_id'])
            ->first();
        $this->assertSame(200, (int) $master->average_cost);
    }

    private function receiveBatch(string $batchNumber, float $quantity, string $expiry, int $unitCost = 100): void
    {
        $this->authCompany()->postJson('/api/company/inventory/opening-stocks', [
            'branch_id' => $this->fixtures['from_branch_id'],
            'item_id' => $this->fixtures['item_id'],
            'item_unit_id' => $this->fixtures['item_unit_id'],
            'batch_number' => $batchNumber,
            'expiry_date' => $expiry,
            'quantity' => $quantity,
            'unit_cost' => $unitCost,
            'fiscal_year_id' => $this->fixtures['fiscal_year_id'],
        ])->assertStatus(201);
    }

    private function issueFromStock(float $quantity, ?int $batchId = null): TestResponse
    {
        return $this->authCompany()->postJson('/api/company/inventory/stock-movements', array_filter([
            'item_id' => $this->fixtures['item_id'],
            'item_unit_id' => $this->fixtures['item_unit_id'],
            'branch_id' => $this->fixtures['from_branch_id'],
            'type_code' => 'adjustment_down',
            'quantity' => $quantity,
            'stock_batch_id' => $batchId,
            'reference_type' => 'test',
            'reference_id' => 1,
        ], fn ($v) => $v !== null));
    }

    private function batch(string $batchNumber): object
    {
        return DB::connection('company')->table('stock_batches')
            ->where('item_id', $this->fixtures['item_id'])
            ->where('batch_number', $batchNumber)
            ->firstOrFail();
    }
}
