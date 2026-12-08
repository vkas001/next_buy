<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use Ibiz\Modules\Inventory\Services\StockPeriodBalanceService;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * Fiscal-year stock balances (audit HIGH-4): snapshot a year's closing balance
 * and carry it forward into the next year as an opening balance.
 */
class StockPeriodBalanceTest extends TenantTestCase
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

    public function test_snapshot_writes_closing_balance_for_the_fiscal_year(): void
    {
        $this->seedStock(100);

        $count = $this->withinCompanyContext(function (): int {
            $fiscalYear = FiscalYear::on('company')->findOrFail($this->fixtures['fiscal_year_id']);

            return app(StockPeriodBalanceService::class)->snapshot($fiscalYear);
        });

        $this->assertSame(1, $count);

        $row = DB::connection('company')->table('stock_period_balances')
            ->where('fiscal_year_id', $this->fixtures['fiscal_year_id'])
            ->first();

        $this->assertNotNull($row);
        $this->assertSame(0.0, (float) $row->opening_quantity, 'opening');
        $this->assertSame(100.0, (float) $row->closing_quantity, 'closing');
        $this->assertSame(100, (int) $row->closing_average_cost, 'avg cost');
        $this->assertSame(10000, (int) $row->total_value, 'total value');
    }

    public function test_carry_forward_seeds_next_year_opening_balance(): void
    {
        $this->seedStock(100);

        $this->withinCompanyContext(function (): void {
            $from = FiscalYear::on('company')->findOrFail($this->fixtures['fiscal_year_id']);
            $to = FiscalYear::on('company')->create([
                'rank' => 2,
                'name' => 'FY 2082/83',
                'code' => 'FY2082',
                'start_date' => '2025-07-17',
                'end_date' => '2026-07-16',
                'is_current' => false,
                'allow_entry' => true,
                'is_active' => true,
                'is_closed' => false,
            ]);

            app(StockPeriodBalanceService::class)->carryForward($from, $to);
            $this->nextFiscalYearId = (int) $to->id;
        });

        $row = DB::connection('company')->table('stock_period_balances')
            ->where('fiscal_year_id', $this->nextFiscalYearId)
            ->first();

        $this->assertNotNull($row);
        $this->assertSame(100.0, (float) $row->opening_quantity);
        $this->assertSame(100.0, (float) $row->closing_quantity);
    }

    private int $nextFiscalYearId = 0;

    private function seedStock(float $quantity): void
    {
        $this->authCompany()->postJson('/api/company/inventory/opening-stocks', [
            'branch_id' => $this->fixtures['from_branch_id'],
            'item_id' => $this->fixtures['item_id'],
            'item_unit_id' => $this->fixtures['item_unit_id'],
            'quantity' => $quantity,
            'unit_cost' => 100,
            'fiscal_year_id' => $this->fixtures['fiscal_year_id'],
        ])->assertStatus(201);
    }
}
