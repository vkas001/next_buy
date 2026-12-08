<?php

declare(strict_types=1);

namespace Tests\Feature\Purchase;

use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Purchase\Exceptions\PurchaseBlockerException;
use Ibiz\Modules\Purchase\Models\PurchaseBill;
use Ibiz\Modules\Purchase\Models\SupplierPayment;
use Ibiz\Modules\Purchase\Services\SupplierPaymentService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * Supplier payment lifecycle: allocation capping, over-allocation guard,
 * balanced voucher posting, bill balance update and idempotency.
 *
 * @group purchase
 */
class SupplierPaymentApiTest extends TenantTestCase
{
    use InteractsWithPurchaseCompanyDatabase;

    private int $fiscalYearId;

    private int $supplierAccountId;

    private int $cashAccountId;

    private int $billId;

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
                'account_id' => 9001,
                'code' => 'SUPPLIER_TEST',
                'alias' => 'Supplier Test',
                'is_active' => true,
            ])->id;

            $this->cashAccountId = (int) CompanyAccount::on('company')->create([
                'account_id' => 9002,
                'code' => 'CASH',
                'alias' => 'Cash Account',
                'is_active' => true,
            ])->id;

            $this->billId = (int) PurchaseBill::on('company')->create([
                'fiscal_year_id' => $this->fiscalYearId,
                'supplier_account_id' => $this->supplierAccountId,
                'bill_no' => 'PB-TEST-0001',
                'bill_date' => now()->toDateString(),
                'status' => 'posted',
                'subtotal' => 10000,
                'discount_total' => 0,
                'tax_total' => 0,
                'sundry_total' => 0,
                'grand_total' => 10000,
                'paid_amount' => 0,
                'balance_amount' => 10000,
            ])->id;
        });
    }

    protected function tearDown(): void
    {
        $this->rollbackPurchaseCompanyDatabase();

        parent::tearDown();
    }

    public function test_allocation_is_capped_at_the_bill_balance(): void
    {
        $this->withinCompany(function (): void {
            $payment = app(SupplierPaymentService::class)->create([
                'fiscal_year_id' => $this->fiscalYearId,
                'supplier_account_id' => $this->supplierAccountId,
                'payment_date' => now()->toDateString(),
                'cash_bank_account_id' => $this->cashAccountId,
                'amount' => 20000,
                'allocations' => [
                    ['purchase_bill_id' => $this->billId, 'amount' => 15000],
                ],
            ], (int) $this->managementUser->id);

            $this->assertCount(1, $payment->allocations);
            $this->assertSame(10000, (int) $payment->allocations->first()->amount);
        });
    }

    public function test_total_allocations_cannot_exceed_the_payment_amount(): void
    {
        $this->withinCompany(function (): void {
            $this->assertBlocker('supplier_payment_over_allocation', function (): void {
                app(SupplierPaymentService::class)->create([
                    'fiscal_year_id' => $this->fiscalYearId,
                    'supplier_account_id' => $this->supplierAccountId,
                    'payment_date' => now()->toDateString(),
                    'cash_bank_account_id' => $this->cashAccountId,
                    'amount' => 5000,
                    'allocations' => [
                        ['purchase_bill_id' => $this->billId, 'amount' => 8000],
                    ],
                ], (int) $this->managementUser->id);
            });
        });
    }

    public function test_post_posts_exactly_one_balanced_voucher_and_updates_the_bill(): void
    {
        $this->withinCompany(function (): void {
            $payment = app(SupplierPaymentService::class)->create([
                'fiscal_year_id' => $this->fiscalYearId,
                'supplier_account_id' => $this->supplierAccountId,
                'payment_date' => now()->toDateString(),
                'cash_bank_account_id' => $this->cashAccountId,
                'amount' => 10000,
                'allocations' => [
                    ['purchase_bill_id' => $this->billId, 'amount' => 10000],
                ],
            ], (int) $this->managementUser->id);

            $posted = app(SupplierPaymentService::class)->post($payment);

            $this->assertSame('posted', $posted->status);
            $this->assertNotNull($posted->posted_at);

            $vouchers = DB::connection('company')->table('vouchers')
                ->where('source_type', 'supplier_payment')
                ->where('source_id', $posted->id)
                ->get();

            $this->assertCount(1, $vouchers);

            $details = DB::connection('company')->table('voucher_details')
                ->where('voucher_id', $vouchers->first()->id)
                ->get();

            $debit = (int) $details->where('type', 'D')->sum('amount');
            $credit = (int) $details->where('type', 'C')->sum('amount');

            $this->assertSame($debit, $credit);
            $this->assertSame(10000, $debit);
            $this->assertSame(2, $details->count());

            $bill = PurchaseBill::on('company')->findOrFail($this->billId);
            $this->assertSame(10000, (int) $bill->paid_amount);
            $this->assertSame(0, (int) $bill->balance_amount);
        });
    }

    public function test_double_post_is_idempotent(): void
    {
        $this->withinCompany(function (): void {
            $payment = app(SupplierPaymentService::class)->create([
                'fiscal_year_id' => $this->fiscalYearId,
                'supplier_account_id' => $this->supplierAccountId,
                'payment_date' => now()->toDateString(),
                'cash_bank_account_id' => $this->cashAccountId,
                'amount' => 10000,
                'allocations' => [
                    ['purchase_bill_id' => $this->billId, 'amount' => 10000],
                ],
            ], (int) $this->managementUser->id);

            app(SupplierPaymentService::class)->post($payment);
            app(SupplierPaymentService::class)->post($payment->fresh());

            $voucherCount = DB::connection('company')->table('vouchers')
                ->where('source_type', 'supplier_payment')
                ->where('source_id', $payment->id)
                ->count();

            $this->assertSame(1, $voucherCount);

            $bill = PurchaseBill::on('company')->findOrFail($this->billId);
            $this->assertSame(10000, (int) $bill->paid_amount);
            $this->assertSame(0, (int) $bill->balance_amount);

            $status = SupplierPayment::on('company')->findOrFail($payment->id)->status;
            $this->assertSame('posted', $status);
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
