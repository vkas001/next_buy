<?php

declare(strict_types=1);

namespace Tests\Feature;

use Ibiz\Modules\Reports\Services\BatchExpiryReport;
use Ibiz\Modules\Reports\Services\LowStockReport;
use Ibiz\Modules\Reports\Services\SalesRegisterReport;
use Ibiz\Modules\Reports\Services\StockLedgerReport;
use Ibiz\Modules\Reports\Services\StockSummaryReport;
use Ibiz\Modules\Reports\Services\StockValuationReport;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * Reports — stock summary, stock ledger, low stock and sales register data
 * providers over the company database (integer minor-unit money).
 */
class ReportStockSalesTest extends TenantTestCase
{
    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->companyId = (int) $this->company->id;

        $this->provisionCompanyDatabase();
    }

    protected function tearDown(): void
    {
        DB::purge('company');
        config()->offsetUnset('database.connections.company');

        foreach (glob(database_path('ibiz_test_c*')) ?: [] as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    public function test_stock_summary_values_on_hand_inventory(): void
    {
        $itemId = $this->seedInventory();

        $data = $this->report(fn (): array => app(StockSummaryReport::class)->build());

        $this->assertSame(5000, $data['totals']['value']);
        $this->assertSame(5.0, (float) $data['totals']['quantity']);

        $row = collect($data['rows'])->firstWhere('item_id', $itemId);
        $this->assertNotNull($row);
        $this->assertSame(1000, $row['average_cost']);
        $this->assertSame(5000, $row['value']);
        $this->assertSame(5.0, (float) $row['quantity']);
    }

    public function test_stock_valuation_values_on_hand_inventory(): void
    {
        $itemId = $this->seedInventory();

        $data = $this->report(fn (): array => app(StockValuationReport::class)->build());

        $this->assertSame(5000, $data['totals']['value']);

        $row = collect($data['rows'])->firstWhere('item_id', $itemId);
        $this->assertNotNull($row);
        $this->assertSame(1000, $row['average_cost']);
        $this->assertSame(5000, $row['value']);
    }

    public function test_batch_expiry_report_exposes_shape(): void
    {
        $this->seedInventory();

        $data = $this->report(fn (): array => app(BatchExpiryReport::class)->build(null, 30));

        $this->assertArrayHasKey('rows', $data);
        $this->assertArrayHasKey('totals', $data);
        $this->assertIsArray($data['rows']);
    }

    public function test_low_stock_lists_items_at_or_below_reorder_level(): void
    {
        $itemId = $this->seedInventory();

        $data = $this->report(fn (): array => app(LowStockReport::class)->build());

        $this->assertSame(1, $data['totals']['count']);

        $row = collect($data['rows'])->firstWhere('item_id', $itemId);
        $this->assertNotNull($row);
        $this->assertSame(5.0, (float) $row['current_quantity']);
        $this->assertSame(10.0, (float) $row['reorder_level']);
        $this->assertSame(5.0, (float) $row['shortage']);
    }

    public function test_stock_ledger_returns_running_balance(): void
    {
        $itemId = $this->seedInventory();

        $data = $this->report(fn (): array => app(StockLedgerReport::class)
            ->build($itemId, '2026-01-01', '2026-01-31'));

        $this->assertSame($itemId, $data['item_id']);
        $this->assertCount(1, $data['rows']);
        $this->assertSame(5.0, (float) $data['totals']['in']);
        $this->assertSame(0.0, (float) $data['totals']['out']);

        $row = $data['rows'][0];
        $this->assertSame('ST-1', $row['transaction_number']);
        $this->assertSame(5.0, (float) $row['quantity_in']);
        $this->assertSame(5.0, (float) $row['balance_quantity']);
        $this->assertSame(1000, $row['unit_cost']);
    }

    public function test_sales_register_aggregates_posted_documents(): void
    {
        $this->seedInventory();
        $this->seedSalesDocument();

        $data = $this->report(fn (): array => app(SalesRegisterReport::class)
            ->build('2026-01-01', '2026-01-31'));

        $this->assertCount(1, $data['rows']);
        $this->assertSame(5000, $data['totals']['subtotal']);
        $this->assertSame(0, $data['totals']['discount']);
        $this->assertSame(500, $data['totals']['tax']);
        $this->assertSame(5500, $data['totals']['total']);

        $row = $data['rows'][0];
        $this->assertSame('INV-1', $row['document_number']);
        $this->assertSame('Invoice', $row['type']);
        $this->assertSame('CUST1', $row['customer']);
        $this->assertSame(5000, $row['subtotal']);
        $this->assertSame(5500, $row['total']);
        $this->assertFalse($row['is_pos']);
    }

    /**
     * Insert an item with a stock master (qty 5, avg cost 1000) and a single
     * confirmed stock-in transaction. Returns the item id.
     */
    private function seedInventory(): int
    {
        return $this->withinCompany(function (): int {
            $db = DB::connection('company');

            $typeId = (int) $db->table('item_types')->insertGetId([
                'name' => 'Simple', 'slug' => 'simple', 'code' => 'SIMPLE',
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $itemId = (int) $db->table('items')->insertGetId([
                'name' => 'Widget', 'slug' => 'widget', 'code' => 'W1',
                'item_type_id' => $typeId, 'reorder_level' => 10,
                'track_inventory' => true, 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $unitId = (int) $db->table('item_units')->insertGetId([
                'item_id' => $itemId, 'name' => 'Pieces', 'short_name' => 'pc',
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $db->table('stock_masters')->insert([
                'item_id' => $itemId, 'item_unit_id' => $unitId,
                'current_quantity' => 5, 'average_cost' => 1000, 'reorder_level' => 10,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $transactionTypeId = (int) $db->table('stock_transaction_types')->insertGetId([
                'code' => 'PURCHASE_IN', 'name' => 'Purchase In', 'movement_type' => 'in',
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $db->table('stock_transactions')->insert([
                'transaction_number' => 'ST-1',
                'item_id' => $itemId,
                'item_unit_id' => $unitId,
                'stock_transaction_type_id' => $transactionTypeId,
                'quantity' => 5,
                'unit_cost' => 1000,
                'quantity_in' => 5,
                'quantity_out' => 0,
                'balance_quantity' => 5,
                'reference_type' => 'opening',
                'reference_id' => 1,
                'reference_number' => 'OP-1',
                'status' => 'confirmed',
                'transaction_date' => '2026-01-10 09:00:00',
                'movement_date_en' => '2026-01-10',
                'created_by' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return $itemId;
        });
    }

    private function seedSalesDocument(): void
    {
        $this->withinCompany(function (): void {
            $db = DB::connection('company');

            $customerId = (int) $db->table('company_accounts')->insertGetId([
                'account_id' => 1, 'code' => 'CUST1', 'alias' => 'Customer One',
                'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);

            $documentTypeId = (int) $db->table('sales_document_types')->insertGetId([
                'name' => 'Invoice', 'code' => 'INV',
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $itemId = (int) $db->table('items')->where('code', 'W1')->value('id');
            $unitId = (int) $db->table('item_units')->where('item_id', $itemId)->value('id');

            $documentId = (int) $db->table('sales_documents')->insertGetId([
                'document_number' => 'INV-1',
                'sales_document_type_id' => $documentTypeId,
                'document_status' => 'posted',
                'document_date' => '2026-01-15',
                'company_customer_id' => $customerId,
                'subtotal' => 5000,
                'discount_amount' => 0,
                'tax_amount' => 500,
                'total_amount' => 5500,
                'is_pos' => false,
                'created_by_user_id' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $db->table('sales_document_items')->insert([
                'sales_document_id' => $documentId,
                'line_no' => 1,
                'item_id' => $itemId,
                'item_unit_id' => $unitId,
                'quantity' => 1,
                'unit_price' => 5000,
                'tax_amount' => 500,
                'net_amount' => 5000,
                'status' => 'pending',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function report(callable $callback): array
    {
        return $this->withinCompany($callback);
    }

    private function withinCompany(callable $callback): mixed
    {
        return $this->withinTenant(function () use ($callback): mixed {
            config(['tenant.company_id' => $this->companyId]);

            return $callback();
        });
    }

    private function provisionCompanyDatabase(): void
    {
        $dbPath = database_path('ibiz_test_c'.$this->companyId);

        DB::purge('company');

        if (is_file($dbPath)) {
            @unlink($dbPath);
        }

        if (! is_file($dbPath)) {
            touch($dbPath);
        }

        config([
            'database.connections.company' => [
                'driver' => 'sqlite',
                'database' => $dbPath,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);
        DB::purge('company');

        Artisan::call('migrate:fresh', [
            '--database' => 'company',
            '--path' => [
                database_path('migrations/tenant/00_foundation'),
                database_path('migrations/tenant/01_company'),
                database_path('migrations/tenant/12_promotion'),
                database_path('migrations/tenant/14_terminal'),
                base_path('packages/modules/accounting/database/migrations/company'),
                base_path('packages/modules/inventory/database/migrations/company'),
                base_path('packages/modules/masters/database/migrations/company'),
                base_path('packages/modules/tax/database/migrations/company'),
                base_path('packages/modules/sales/database/migrations/company'),
            ],
            '--force' => true,
            '--realpath' => true,
        ]);
        DB::purge('company');
    }
}
