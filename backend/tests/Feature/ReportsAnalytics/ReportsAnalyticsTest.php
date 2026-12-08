<?php

declare(strict_types=1);

namespace Tests\Feature\ReportsAnalytics;

use Ibiz\Modules\Reports\Services\CashFlowStatementReport;
use Ibiz\Modules\Reports\Services\DemandForecastReport;
use Ibiz\Modules\Reports\Services\InventoryTurnoverReport;
use Illuminate\Support\Facades\DB;

/**
 * S7 reports analytics — cash flow statement (direct method over vouchers),
 * inventory turnover / deadstock, and demand forecasting over a provisioned
 * company database. Money is integer minor units.
 */
class ReportsAnalyticsTest extends ReportsAnalyticsTenantTestCase
{
    use InteractsWithReportsCompany;

    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->companyId = (int) $this->company->id;

        $this->provisionCompanyDatabase($this->companyId);
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_cash_flow_statement_sections_reconcile_to_the_cash_change(): void
    {
        $this->seedCashFlowVouchers();

        $data = $this->onCompany(
            $this->companyId,
            fn (): array => app(CashFlowStatementReport::class)->build('2026-01-01', '2026-01-31'),
        );

        $this->assertSame(100000, $data['operating']['net']);
        $this->assertSame(100000, $data['operating']['inflow']);
        $this->assertSame(0, $data['operating']['outflow']);
        $this->assertSame(-50000, $data['investing']['net']);
        $this->assertSame(50000, $data['investing']['outflow']);
        $this->assertSame(0, $data['financing']['net']);

        $this->assertSame(50000, $data['net_change']);
        $this->assertSame(0, $data['opening_cash']);
        $this->assertSame(50000, $data['closing_cash']);

        $operatingLine = collect($data['operating']['lines'])->firstWhere('code', 'SALES');
        $this->assertNotNull($operatingLine);
        $this->assertSame(100000, $operatingLine['amount']);
    }

    public function test_inventory_turnover_classifies_dead_slow_and_fast_items(): void
    {
        $this->seedInventoryMovements();

        $data = $this->onCompany(
            $this->companyId,
            fn (): array => app(InventoryTurnoverReport::class)->build(null, '2026-01-01', '2026-01-31'),
        );

        $this->assertSame(3, $data['totals']['count']);
        $this->assertSame(1, $data['totals']['dead']);
        $this->assertSame(1, $data['totals']['slow']);
        $this->assertSame(1, $data['totals']['fast']);

        $byName = collect($data['rows'])->keyBy('name');
        $this->assertSame('dead', $byName['Item B']['class']);
        $this->assertNull($byName['Item B']['last_out_date']);
        $this->assertSame('slow', $byName['Item C']['class']);
        $this->assertSame('fast', $byName['Item A']['class']);
        $this->assertSame(1.0, $byName['Item A']['turnover']);

        $dead = $this->onCompany(
            $this->companyId,
            fn (): array => app(InventoryTurnoverReport::class)->build(null, '2026-01-01', '2026-01-31', 'dead'),
        );
        $this->assertSame(1, $dead['totals']['count']);
        $this->assertSame('Item B', $dead['rows'][0]['name']);
    }

    public function test_demand_forecast_projects_stockout_from_velocity(): void
    {
        $this->seedDemandSales();

        $data = $this->onCompany(
            $this->companyId,
            fn (): array => app(DemandForecastReport::class)->build(null, 90, 7, '2026-01-31'),
        );

        $this->assertSame(2, $data['totals']['items']);
        $this->assertSame(1, $data['totals']['at_risk']);
        $this->assertStringContainsString('heuristic', $data['note']);

        // Sorted soonest-first: Item E (on hand 2, velocity 30/90) stockouts first.
        $first = $data['rows'][0];
        $this->assertSame('Item E', $first['name']);
        $this->assertSame(6, $first['days_to_stockout']);
        $this->assertSame('stockout', $first['risk']);
        $this->assertSame('2026-02-06', $first['projected_stockout_date']);

        $second = $data['rows'][1];
        $this->assertSame('Item D', $second['name']);
        $this->assertSame(300, $second['days_to_stockout']);
        $this->assertSame('ok', $second['risk']);
    }

    public function test_new_analytics_endpoints_are_registered_and_gated(): void
    {
        $headers = ['X-Tenant-ID' => $this->tenant->id];

        $this->withHeaders($headers)->getJson('/api/company/reports/cash-flow')->assertStatus(401);
        $this->withHeaders($headers)->getJson('/api/company/reports/inventory-turnover')->assertStatus(401);
        $this->withHeaders($headers)->getJson('/api/company/reports/demand-forecast')->assertStatus(401);
    }

    private function seedCashFlowVouchers(): void
    {
        $this->onCompany($this->companyId, function (): void {
            $db = DB::connection('company');

            $cash = (int) $db->table('company_accounts')->insertGetId([
                'account_id' => 1, 'code' => 'CASH', 'alias' => 'Cash in Hand', 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $sales = (int) $db->table('company_accounts')->insertGetId([
                'account_id' => 2, 'code' => 'SALES', 'alias' => 'Sales Income', 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $fixed = (int) $db->table('company_accounts')->insertGetId([
                'account_id' => 3, 'code' => 'FIXED_ASSET', 'alias' => 'Fixed Assets', 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $typeId = (int) $db->table('voucher_types')->insertGetId([
                'name' => 'Journal', 'code' => 'JRN', 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $receipt = (int) $db->table('vouchers')->insertGetId([
                'voucher_type_id' => $typeId, 'number' => 'V-1', 'date' => '2026-01-15',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $db->table('voucher_details')->insert([
                ['voucher_id' => $receipt, 'company_account_id' => $cash, 'type' => 'D', 'amount' => 100000, 'created_at' => now(), 'updated_at' => now()],
                ['voucher_id' => $receipt, 'company_account_id' => $sales, 'type' => 'C', 'amount' => 100000, 'created_at' => now(), 'updated_at' => now()],
            ]);

            $purchase = (int) $db->table('vouchers')->insertGetId([
                'voucher_type_id' => $typeId, 'number' => 'V-2', 'date' => '2026-01-20',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $db->table('voucher_details')->insert([
                ['voucher_id' => $purchase, 'company_account_id' => $fixed, 'type' => 'D', 'amount' => 50000, 'created_at' => now(), 'updated_at' => now()],
                ['voucher_id' => $purchase, 'company_account_id' => $cash, 'type' => 'C', 'amount' => 50000, 'created_at' => now(), 'updated_at' => now()],
            ]);
        });
    }

    private function seedInventoryMovements(): void
    {
        $this->onCompany($this->companyId, function (): void {
            $db = DB::connection('company');

            $typeId = (int) $db->table('item_types')->insertGetId([
                'name' => 'Simple', 'slug' => 'simple', 'code' => 'SIMPLE',
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $moveTypeId = (int) $db->table('stock_transaction_types')->insertGetId([
                'code' => 'SALE_OUT', 'name' => 'Sale Out', 'movement_type' => 'out',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $inTypeId = (int) $db->table('stock_transaction_types')->insertGetId([
                'code' => 'PURCHASE_IN', 'name' => 'Purchase In', 'movement_type' => 'in',
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $items = [
                ['name' => 'Item A', 'code' => 'W-A', 'quantity' => 5, 'average_cost' => 1000, 'out' => 5, 'in' => 5],
                ['name' => 'Item B', 'code' => 'W-B', 'quantity' => 10, 'average_cost' => 1000, 'out' => 0, 'in' => 0],
                ['name' => 'Item C', 'code' => 'W-C', 'quantity' => 100, 'average_cost' => 1000, 'out' => 10, 'in' => 0],
            ];

            foreach ($items as $index => $item) {
                $itemId = (int) $db->table('items')->insertGetId([
                    'name' => $item['name'], 'slug' => strtolower(str_replace(' ', '-', $item['name'])),
                    'code' => $item['code'], 'item_type_id' => $typeId, 'reorder_level' => 0,
                    'track_inventory' => true, 'is_active' => true,
                    'created_at' => now(), 'updated_at' => now(),
                ]);

                $unitId = (int) $db->table('item_units')->insertGetId([
                    'item_id' => $itemId, 'name' => 'Pieces', 'short_name' => 'pc',
                    'created_at' => now(), 'updated_at' => now(),
                ]);

                $db->table('stock_masters')->insert([
                    'item_id' => $itemId, 'item_unit_id' => $unitId,
                    'current_quantity' => $item['quantity'], 'average_cost' => $item['average_cost'],
                    'created_at' => now(), 'updated_at' => now(),
                ]);

                if ($item['in'] > 0) {
                    $db->table('stock_transactions')->insert([
                        'transaction_number' => 'ST-'.$index.'-IN', 'item_id' => $itemId, 'item_unit_id' => $unitId,
                        'stock_transaction_type_id' => $inTypeId, 'quantity' => $item['in'], 'unit_cost' => 1000,
                        'quantity_in' => $item['in'], 'quantity_out' => 0, 'balance_quantity' => $item['in'],
                        'reference_type' => 'opening', 'reference_id' => 1,
                        'status' => 'confirmed', 'transaction_date' => '2026-01-05 09:00:00',
                        'created_by' => 1, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }

                if ($item['out'] > 0) {
                    $db->table('stock_transactions')->insert([
                        'transaction_number' => 'ST-'.$index.'-OUT', 'item_id' => $itemId, 'item_unit_id' => $unitId,
                        'stock_transaction_type_id' => $moveTypeId, 'quantity' => $item['out'], 'unit_cost' => 1000,
                        'quantity_in' => 0, 'quantity_out' => $item['out'], 'balance_quantity' => 0,
                        'reference_type' => 'sale', 'reference_id' => 1,
                        'status' => 'confirmed', 'transaction_date' => '2026-01-12 09:00:00',
                        'created_by' => 1, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        });
    }

    private function seedDemandSales(): void
    {
        $this->onCompany($this->companyId, function (): void {
            $db = DB::connection('company');

            $typeId = (int) $db->table('item_types')->insertGetId([
                'name' => 'Simple', 'slug' => 'simple', 'code' => 'SIMPLE',
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $makeItem = function (string $name, string $code, float $quantity) use ($db, $typeId): int {
                $itemId = (int) $db->table('items')->insertGetId([
                    'name' => $name, 'slug' => strtolower(str_replace(' ', '-', $name)),
                    'code' => $code, 'item_type_id' => $typeId, 'reorder_level' => 0,
                    'track_inventory' => true, 'is_active' => true,
                    'created_at' => now(), 'updated_at' => now(),
                ]);

                $unitId = (int) $db->table('item_units')->insertGetId([
                    'item_id' => $itemId, 'name' => 'Pieces', 'short_name' => 'pc',
                    'created_at' => now(), 'updated_at' => now(),
                ]);

                $db->table('stock_masters')->insert([
                    'item_id' => $itemId, 'item_unit_id' => $unitId,
                    'current_quantity' => $quantity, 'average_cost' => 1000,
                    'created_at' => now(), 'updated_at' => now(),
                ]);

                return $itemId;
            };

            $itemD = $makeItem('Item D', 'W-D', 100);
            $itemE = $makeItem('Item E', 'W-E', 2);

            $documentId = (int) $db->table('sales_documents')->insertGetId([
                'document_number' => 'INV-1',
                'document_status' => 'posted',
                'document_date' => '2026-01-15',
                'subtotal' => 0, 'tax_amount' => 0, 'total_amount' => 0,
                'created_by_user_id' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            foreach ([$itemD, $itemE] as $itemId) {
                $unitId = (int) $db->table('item_units')->where('item_id', $itemId)->value('id');

                $db->table('sales_document_items')->insert([
                    'sales_document_id' => $documentId,
                    'line_no' => 1,
                    'item_id' => $itemId,
                    'item_unit_id' => $unitId,
                    'quantity' => 30,
                    'unit_price' => 1000,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
    }
}
