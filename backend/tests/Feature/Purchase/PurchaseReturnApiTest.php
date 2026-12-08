<?php

declare(strict_types=1);

namespace Tests\Feature\Purchase;

use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Ibiz\Modules\Accounting\Models\Voucher\TdsEntry;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemType;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Stock\StockMaster;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Purchase\Exceptions\PurchaseBlockerException;
use Ibiz\Modules\Purchase\Models\PurchaseBill;
use Ibiz\Modules\Purchase\Models\PurchaseBillItem;
use Ibiz\Modules\Purchase\Models\PurchaseType;
use Ibiz\Modules\Purchase\Services\PurchaseReturnService;
use Ibiz\Modules\Tax\Models\TdsCategory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * Purchase return / debit note lifecycle: over-return guard, balanced reversal
 * voucher with proportional VAT/TDS reversal, stock out at the original bill
 * line cost, and idempotency.
 *
 * @group purchase
 */
class PurchaseReturnApiTest extends TenantTestCase
{
    use InteractsWithPurchaseCompanyDatabase;

    private int $fiscalYearId;

    private int $supplierAccountId;

    private int $purchaseAccountId;

    private int $inputVatAccountId;

    private int $tdsPayableAccountId;

    private int $billId;

    private int $billItemId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootPurchaseCompanyDatabase();

        $this->withinCompany(function (): void {
            Auth::guard('api')->setUser($this->managementUser);

            $this->fiscalYearId = (int) FiscalYear::on('company')->create([
                'rank' => 1,
                'name' => '2081/82',
                'code' => '2081-82',
                'start_date' => '2024-07-17',
                'end_date' => '2025-07-16',
                'is_current' => true,
                'allow_entry' => true,
                'is_active' => true,
                'is_closed' => false,
            ])->id;

            $this->supplierAccountId = (int) CompanyAccount::on('company')->create([
                'account_id' => 9101,
                'code' => 'SUPPLIER_TEST',
                'alias' => 'Supplier Test',
                'is_active' => true,
            ])->id;

            $this->purchaseAccountId = (int) CompanyAccount::on('company')->create([
                'account_id' => 9102,
                'code' => 'PURCHASE',
                'alias' => 'Purchase Account',
                'is_active' => true,
            ])->id;

            $this->inputVatAccountId = (int) CompanyAccount::on('company')->create([
                'account_id' => 9103,
                'code' => 'INPUT_VAT',
                'alias' => 'Input VAT',
                'is_active' => true,
            ])->id;

            $this->tdsPayableAccountId = (int) CompanyAccount::on('company')->create([
                'account_id' => 9104,
                'code' => 'TDS_PAYABLE',
                'alias' => 'TDS Payable',
                'is_active' => true,
            ])->id;

            $purchaseTypeId = (int) PurchaseType::on('company')->create([
                'name' => 'Local Goods',
                'code' => 'LOCAL_GOODS',
                'purchase_nature' => 'local_goods',
                'tax_mode' => 'taxable',
                'default_company_account_id' => $this->purchaseAccountId,
                'vat_claimable' => true,
                'is_active' => true,
            ])->id;

            $itemTypeId = (int) ItemType::on('company')->create([
                'name' => 'Simple',
                'slug' => 'simple',
                'code' => 'SIMPLE',
                'track_inventory' => true,
                'is_active' => true,
            ])->id;

            $itemId = (int) Item::on('company')->create([
                'name' => 'Returnable Widget',
                'slug' => 'returnable-widget',
                'code' => 'WIDGET-RET',
                'item_type_id' => $itemTypeId,
                'track_inventory' => true,
                'is_active' => true,
            ])->id;

            $itemUnitId = (int) ItemUnit::on('company')->create([
                'item_id' => $itemId,
                'name' => 'Piece',
                'conversion_factor' => 1,
                'is_main' => true,
                'is_active' => true,
                'category' => 'count',
            ])->id;

            $this->billId = (int) PurchaseBill::on('company')->create([
                'fiscal_year_id' => $this->fiscalYearId,
                'supplier_account_id' => $this->supplierAccountId,
                'purchase_type_id' => $purchaseTypeId,
                'bill_no' => 'PB-RET-0001',
                'bill_date' => now()->toDateString(),
                'status' => 'posted',
                'subtotal' => 1000,
                'discount_total' => 0,
                'tax_total' => 130,
                'sundry_total' => 0,
                'grand_total' => 1130,
                'paid_amount' => 0,
                'balance_amount' => 1130,
            ])->id;

            $this->billItemId = (int) PurchaseBillItem::on('company')->create([
                'purchase_bill_id' => $this->billId,
                'item_id' => $itemId,
                'item_unit_id' => $itemUnitId,
                'quantity' => 10,
                'rate' => 100,
                'discount_amount' => 0,
                'tax_amount' => 130,
                'line_total' => 1130,
            ])->id;

            // The bill implies the goods were received; seed the stock the
            // return will move OUT (negative-stock guard blocks otherwise).
            StockMaster::on('company')->create([
                'branch_id' => null,
                'item_id' => $itemId,
                'item_variant_id' => null,
                'item_unit_id' => $itemUnitId,
                'opening_quantity' => 10,
                'opening_value' => 1000,
                'current_quantity' => 10,
                'reserved_quantity' => 0,
                'available_quantity' => 10,
                'unit_quantity' => 10,
                'average_cost' => 100,
                'last_purchase_cost' => 100,
                'minimum_stock_level' => 0,
                'maximum_stock_level' => 0,
                'reorder_level' => 0,
                'stock_status' => 'healthy',
            ]);

            $tdsCategoryId = (int) TdsCategory::on('company')->create([
                'name' => 'Test TDS',
                'rate' => 1.5,
                'is_active' => true,
            ])->id;

            TdsEntry::on('company')->create([
                'fiscal_year_id' => $this->fiscalYearId,
                'source_type' => 'purchase_bill',
                'source_id' => $this->billId,
                'tds_category_id' => $tdsCategoryId,
                'base_amount' => 1000,
                'rate' => 1.5,
                'tds_amount' => 100,
                'entry_date_en' => now()->toDateString(),
                'status' => 'posted',
            ]);
        });
    }

    protected function tearDown(): void
    {
        $this->rollbackPurchaseCompanyDatabase();

        parent::tearDown();
    }

    public function test_over_return_is_blocked(): void
    {
        $this->withinCompany(function (): void {
            $this->assertBlocker('purchase_return_over_return', function (): void {
                app(PurchaseReturnService::class)->create([
                    'purchase_bill_id' => $this->billId,
                    'return_date' => now()->toDateString(),
                    'items' => [
                        ['purchase_bill_item_id' => $this->billItemId, 'quantity' => 11],
                    ],
                ], (int) $this->managementUser->id);
            });
        });
    }

    public function test_post_creates_one_balanced_reversal_voucher_with_proportional_vat_and_tds(): void
    {
        $this->withinCompany(function (): void {
            $return = app(PurchaseReturnService::class)->create([
                'purchase_bill_id' => $this->billId,
                'return_date' => now()->toDateString(),
                'reverse_tds' => true,
                'items' => [
                    ['purchase_bill_item_id' => $this->billItemId, 'quantity' => 5],
                ],
            ], (int) $this->managementUser->id);

            $posted = app(PurchaseReturnService::class)->post($return);

            $this->assertSame('posted', $posted->status);
            $this->assertSame(500, (int) $posted->taxable_amount);
            $this->assertSame(65, (int) $posted->tax_amount);
            $this->assertSame(50, (int) $posted->tds_amount);
            $this->assertSame(565, (int) $posted->grand_total);

            $vouchers = DB::connection('company')->table('vouchers')
                ->where('source_type', 'purchase_return')
                ->where('source_id', $posted->id)
                ->get();

            $this->assertCount(1, $vouchers);

            $details = DB::connection('company')->table('voucher_details')
                ->where('voucher_id', $vouchers->first()->id)
                ->get();

            $debit = (int) $details->where('type', 'D')->sum('amount');
            $credit = (int) $details->where('type', 'C')->sum('amount');

            $this->assertSame(565, $debit);
            $this->assertSame(565, $credit);

            $this->assertSame(515, (int) $details
                ->where('type', 'D')
                ->where('company_account_id', $this->supplierAccountId)
                ->sum('amount'));
            $this->assertSame(50, (int) $details
                ->where('type', 'D')
                ->where('company_account_id', $this->tdsPayableAccountId)
                ->sum('amount'));
            $this->assertSame(500, (int) $details
                ->where('type', 'C')
                ->where('company_account_id', $this->purchaseAccountId)
                ->sum('amount'));
            $this->assertSame(65, (int) $details
                ->where('type', 'C')
                ->where('company_account_id', $this->inputVatAccountId)
                ->sum('amount'));
        });
    }

    public function test_post_moves_stock_out_at_the_original_bill_line_cost(): void
    {
        $this->withinCompany(function (): void {
            $return = app(PurchaseReturnService::class)->create([
                'purchase_bill_id' => $this->billId,
                'return_date' => now()->toDateString(),
                'items' => [
                    ['purchase_bill_item_id' => $this->billItemId, 'quantity' => 5],
                ],
            ], (int) $this->managementUser->id);

            $posted = app(PurchaseReturnService::class)->post($return);

            $transactions = DB::connection('company')->table('stock_transactions')
                ->where('reference_type', 'purchase_return')
                ->where('reference_id', $posted->id)
                ->get();

            $this->assertCount(1, $transactions);

            $transaction = $transactions->first();
            $this->assertSame(100, (int) $transaction->unit_cost);
            $this->assertSame('5.000', number_format((float) $transaction->quantity_out, 3, '.', ''));
        });
    }

    public function test_double_post_is_idempotent(): void
    {
        $this->withinCompany(function (): void {
            $return = app(PurchaseReturnService::class)->create([
                'purchase_bill_id' => $this->billId,
                'return_date' => now()->toDateString(),
                'items' => [
                    ['purchase_bill_item_id' => $this->billItemId, 'quantity' => 5],
                ],
            ], (int) $this->managementUser->id);

            app(PurchaseReturnService::class)->post($return);
            app(PurchaseReturnService::class)->post($return->fresh());

            $voucherCount = DB::connection('company')->table('vouchers')
                ->where('source_type', 'purchase_return')
                ->where('source_id', $return->id)
                ->count();

            $stockCount = DB::connection('company')->table('stock_transactions')
                ->where('reference_type', 'purchase_return')
                ->where('reference_id', $return->id)
                ->count();

            $this->assertSame(1, $voucherCount);
            $this->assertSame(1, $stockCount);
        });
    }

    public function test_reverse_restores_stock_and_posts_a_mirror_voucher(): void
    {
        $this->withinCompany(function (): void {
            $return = app(PurchaseReturnService::class)->create([
                'purchase_bill_id' => $this->billId,
                'return_date' => now()->toDateString(),
                'items' => [
                    ['purchase_bill_item_id' => $this->billItemId, 'quantity' => 5],
                ],
            ], (int) $this->managementUser->id);

            $posted = app(PurchaseReturnService::class)->post($return);
            $this->assertSame('posted', $posted->status);

            $service = app(PurchaseReturnService::class);
            $reversed = $service->reverse($posted->fresh(), 'returned in error');

            $this->assertSame('reversed', $reversed->status);
            $this->assertNotNull($reversed->reversal_voucher_id);
            $this->assertSame('returned in error', $reversed->reversal_reason);

            // Mirror voucher is balanced.
            $details = DB::connection('company')->table('voucher_details')
                ->where('voucher_id', $reversed->reversal_voucher_id)
                ->get();
            $this->assertSame(
                (int) $details->where('type', 'D')->sum('amount'),
                (int) $details->where('type', 'C')->sum('amount'),
            );

            // Stock out (post) is offset by stock in (reverse) → net zero.
            $movements = DB::connection('company')->table('stock_transactions')
                ->where('reference_type', 'purchase_return')
                ->where('reference_id', $reversed->id)
                ->get();
            $this->assertSame(
                (float) $movements->sum('quantity_out'),
                (float) $movements->sum('quantity_in'),
            );

            // Idempotent.
            $again = $service->reverse($reversed->fresh());
            $this->assertSame('reversed', $again->status);
        });
    }

    private function assertBlocker(string $code, callable $callback): void
    {
        try {
            $callback();
            $this->fail("Expected PurchaseBlockerException [{$code}].");
        } catch (PurchaseBlockerException $exception) {
            $this->assertSame($code, $exception->getBlocker());
        }
    }
}
