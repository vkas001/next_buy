<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * Standard costing — the third valuation method (design §3 / §15).
 *
 * A per-item standard cost values receipts and issues (so COGS follows the
 * standard layer), and the actual-vs-standard purchase-price variance is
 * surfaced on the ledger rather than absorbed into valuation.
 */
class StandardCostingTest extends StandardCostingTenantTestCase
{
    use InteractsWithInventoryCompany;

    /** @var array<string, int> */
    private array $fixtures;

    protected function companyDatabasePrefix(): string
    {
        return 'ibiz_invstdtest_c';
    }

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

    public function test_receipt_is_valued_at_standard_cost_and_variance_is_surfaced(): void
    {
        $this->setCostingMethod('standard');
        $this->setStandardCost(120);

        $this->receive(10, 150)->assertStatus(201);

        $row = $this->openingLedgerRow();
        $meta = json_decode((string) $row->meta_data, true);

        $this->assertSame(120, (int) $row->unit_cost, 'Receipt is valued at standard cost, not actual.');
        $this->assertSame(120, $meta['standard_unit_cost']);
        $this->assertSame(150, $meta['actual_unit_cost']);
        $this->assertSame(30, $meta['cost_variance'], 'Actual 150 vs standard 120 → +30 unfavorable variance surfaced.');
        $this->assertSame(300, $meta['cost_variance_total']);

        $this->assertSame(120, $this->master()->average_cost);
        $this->assertSame(10.0, (float) $this->master()->current_quantity);
    }

    public function test_issue_is_costed_at_standard_cost(): void
    {
        $this->setCostingMethod('standard');
        $this->setStandardCost(120);

        $this->receive(10, 150)->assertStatus(201);
        $this->issue(4)->assertStatus(201);

        $out = $this->outboundLedgerRow();

        $this->assertSame(120, (int) $out->unit_cost, 'Issues leave at standard cost → COGS = 4 × 120 = 480.');
        $this->assertSame(4.0, (float) $out->quantity_out);
        $this->assertSame(120, $this->master()->average_cost, 'Valuation stays at standard after the issue.');
        $this->assertSame(6.0, (float) $this->master()->current_quantity);
    }

    public function test_method_switch_does_not_corrupt_cogs(): void
    {
        $this->setCostingMethod('weighted_average');
        $this->receive(10, 100)->assertStatus(201);

        $receipt = $this->openingLedgerRow();
        $this->assertSame(100, (int) $receipt->unit_cost);

        // Switch to standard costing after stock already exists.
        $this->setCostingMethod('standard');
        $this->setStandardCost(120);

        $this->issue(5)->assertStatus(201);

        $out = $this->outboundLedgerRow();
        $this->assertSame(120, (int) $out->unit_cost, 'Post-switch issue is costed entirely at standard (no 100/120 blend).');
        $this->assertSame(600, 120 * (int) $out->quantity_out);

        // Already-posted history is immutable: the earlier receipt keeps its cost.
        $this->assertSame(100, (int) $this->openingLedgerRow()->unit_cost);
        $this->assertSame(120, $this->master()->average_cost);
    }

    public function test_unset_standard_cost_falls_back_to_weighted_average(): void
    {
        $this->setCostingMethod('standard');
        // standard_cost left at 0 (unset) → must not zero out valuation.
        $this->receive(10, 150)->assertStatus(201);

        $row = $this->openingLedgerRow();
        $meta = json_decode((string) $row->meta_data, true);

        $this->assertSame(150, (int) $row->unit_cost, 'Unset standard cost falls back to the actual cost.');
        $this->assertFalse(array_key_exists('cost_variance', $meta ?? []), 'No variance is recorded when standard cost is unset.');
        $this->assertSame(150, $this->master()->average_cost);
    }

    public function test_weighted_average_default_is_unchanged_by_standard_costing(): void
    {
        // No company_settings row → weighted average default.
        $this->receive(10, 100)->assertStatus(201);
        $this->receive(10, 200)->assertStatus(201);

        $this->assertSame(150, $this->master()->average_cost, '(10×100 + 10×200) / 20 = 150.');

        $this->issue(5)->assertStatus(201);

        // Weighted average retains the moving average on issue (COGS resolves
        // from the master), and never records a standard-cost variance.
        $this->assertSame(150, $this->master()->average_cost);
        $this->assertSame(15.0, (float) $this->master()->current_quantity);
        $this->assertFalse(array_key_exists('cost_variance', json_decode((string) $this->openingLedgerRow()->meta_data, true) ?? []));
    }

    private function setCostingMethod(string $method): void
    {
        DB::connection('company')->table('company_settings')->delete();
        DB::connection('company')->table('company_settings')->insert([
            'allow_negative_stock' => false,
            'costing_method' => $method,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function setStandardCost(int $standardCost): void
    {
        DB::connection('company')->table('items')
            ->where('id', $this->fixtures['item_id'])
            ->update(['standard_cost' => $standardCost]);
    }

    private function receive(float $quantity, int $unitCost): TestResponse
    {
        return $this->authCompany()->postJson('/api/company/inventory/opening-stocks', [
            'branch_id' => $this->fixtures['from_branch_id'],
            'item_id' => $this->fixtures['item_id'],
            'item_unit_id' => $this->fixtures['item_unit_id'],
            'quantity' => $quantity,
            'unit_cost' => $unitCost,
            'fiscal_year_id' => $this->fixtures['fiscal_year_id'],
        ]);
    }

    private function issue(float $quantity): TestResponse
    {
        return $this->authCompany()->postJson('/api/company/inventory/stock-movements', [
            'item_id' => $this->fixtures['item_id'],
            'item_unit_id' => $this->fixtures['item_unit_id'],
            'branch_id' => $this->fixtures['from_branch_id'],
            'type_code' => 'sale_out',
            'quantity' => $quantity,
            'reference_type' => 'test',
            'reference_id' => 1,
        ]);
    }

    private function openingLedgerRow(): object
    {
        return DB::connection('company')->table('stock_transactions')
            ->where('quantity_in', '>', 0)
            ->where('reference_type', 'opening_stock')
            ->latest('id')
            ->firstOrFail();
    }

    private function outboundLedgerRow(): object
    {
        return DB::connection('company')->table('stock_transactions')
            ->where('quantity_out', '>', 0)
            ->latest('id')
            ->firstOrFail();
    }

    private function master(): object
    {
        return DB::connection('company')->table('stock_masters')
            ->where('branch_id', $this->fixtures['from_branch_id'])
            ->where('item_id', $this->fixtures['item_id'])
            ->firstOrFail();
    }
}
