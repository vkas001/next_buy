<?php

declare(strict_types=1);

namespace Tests\Feature\Purchase;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * S4 — vendor performance read-only aggregates (lead time, fill rate,
 * defect / return ratios).
 */
class VendorPerformanceApiTest extends TenantTestCase
{
    use ProvisionsPurchaseCompanyDatabase;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->purchaseCompanyId = 7714;

        $this->bootPurchaseCompany(['vendor_performance:view']);

        $this->seedVendorHistory();
    }

    protected function tearDown(): void
    {
        $this->cleanupPurchaseCompany();

        parent::tearDown();
    }

    public function test_summary_reports_lead_time_fill_rate_and_ratios(): void
    {
        $this->authCompany()->getJson('/api/company/purchase/vendor-performance')
            ->assertOk()
            ->assertJsonPath('data.0.supplier_account_id', $this->purchaseSupplierAccountId)
            // accepted 9 / ordered 10
            ->assertJsonPath('data.0.fill_rate', 0.9)
            // rejected 1 / received 10
            ->assertJsonPath('data.0.defect_ratio', 0.1)
            // receipt 2026-01-05 - order 2026-01-01
            ->assertJsonPath('data.0.avg_lead_time_days', 4)
            // returned 2 / accepted 9
            ->assertJsonPath('data.0.return_ratio', 0.2222);
    }

    public function test_single_supplier_report(): void
    {
        $this->authCompany()
            ->getJson('/api/company/purchase/vendor-performance/'.$this->purchaseSupplierAccountId)
            ->assertOk()
            ->assertJsonPath('data.fill_rate', 0.9);
    }

    private function seedVendorHistory(): void
    {
        $company = DB::connection('company');

        $poId = (int) $company->table('purchase_orders')->insertGetId([
            'po_number' => 'PO-VP-1',
            'supplier_account_id' => $this->purchaseSupplierAccountId,
            'created_by_user_id' => $this->managementUser->id,
            'order_date' => '2026-01-01',
            'status' => 'submitted',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $company->table('purchase_order_items')->insert([
            'purchase_order_id' => $poId,
            'item_id' => $this->purchaseItemId,
            'item_unit_id' => $this->purchaseItemUnitId,
            'quantity_ordered' => 10,
            'quantity_received' => 10,
            'unit_cost' => 100,
            'subtotal' => 1000,
            'total_amount' => 1000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $grnId = (int) $company->table('good_receipt_notes')->insertGetId([
            'grn_number' => 'GRN-VP-1',
            'purchase_order_id' => $poId,
            'supplier_account_id' => $this->purchaseSupplierAccountId,
            'received_by_user_id' => $this->managementUser->id,
            'receipt_date' => '2026-01-05',
            'status' => 'confirmed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $company->table('good_receipt_items')->insert([
            'good_receipt_note_id' => $grnId,
            'item_id' => $this->purchaseItemId,
            'item_unit_id' => $this->purchaseItemUnitId,
            'quantity_received' => 10,
            'quantity_accepted' => 9,
            'quantity_rejected' => 1,
            'unit_cost' => 100,
            'subtotal' => 900,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $fiscalYearId = (int) $company->table('fiscal_years')->insertGetId([
            'rank' => 1,
            'name' => 'FY 2025/26',
            'code' => 'FY2526',
            'start_date' => '2025-07-17',
            'end_date' => '2026-07-16',
            'is_current' => true,
            'allow_entry' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $billId = (int) $company->table('purchase_bills')->insertGetId([
            'fiscal_year_id' => $fiscalYearId,
            'supplier_account_id' => $this->purchaseSupplierAccountId,
            'bill_no' => 'PB-VP-1',
            'bill_date' => '2026-01-06',
            'status' => 'posted',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $billItemId = (int) $company->table('purchase_bill_items')->insertGetId([
            'purchase_bill_id' => $billId,
            'item_id' => $this->purchaseItemId,
            'item_unit_id' => $this->purchaseItemUnitId,
            'quantity' => 2,
            'rate' => 100,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $returnId = (int) $company->table('purchase_returns')->insertGetId([
            'fiscal_year_id' => $fiscalYearId,
            'purchase_bill_id' => $billId,
            'supplier_account_id' => $this->purchaseSupplierAccountId,
            'return_number' => 'PR-VP-1',
            'return_date' => '2026-01-08',
            'status' => 'posted',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $company->table('purchase_return_items')->insert([
            'purchase_return_id' => $returnId,
            'purchase_bill_item_id' => $billItemId,
            'item_id' => $this->purchaseItemId,
            'item_unit_id' => $this->purchaseItemUnitId,
            'quantity' => 2,
            'rate' => 100,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
