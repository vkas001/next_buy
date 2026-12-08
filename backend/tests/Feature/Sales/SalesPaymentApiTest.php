<?php

declare(strict_types=1);

namespace Tests\Feature\Sales;

use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\TenantTestCase;

/**
 * Sales payment (receipt / collection) lifecycle: pending CRUD, server-side
 * number/change computation, balanced receipt voucher, over-payment guard,
 * idempotent post, cancellation reversal and document paid/balance updates.
 *
 * @group sales
 */
class SalesPaymentApiTest extends TenantTestCase
{
    use InteractsWithSalesCompany;

    /** @var array<string, int> */
    private array $fixtures;

    private int $cashAccountId;

    private int $paymentMethodId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installSalesModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
        $this->fixtures = $this->seedSalesPostingFixtures();
        $this->seedStockMaster(
            $this->fixtures['branch_id'],
            $this->fixtures['item_id'],
            $this->fixtures['item_unit_id'],
            100,
            50,
        );
        $this->seedPaymentFixtures();
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_create_allocates_number_and_is_pending(): void
    {
        $document = $this->postedDocument();

        $response = $this->authCompany()
            ->postJson('/api/company/sales/sales-payments', $this->paymentPayload($document['id'], [
                'amount' => 1000,
                'tender_amount' => 2000,
            ]))
            ->assertCreated();

        $response->assertJsonPath('data.payment_status', 'pending');
        $response->assertJsonPath('data.sales_document_id', $document['id']);
        $response->assertJsonPath('data.amount', 1000);
        $response->assertJsonPath('data.tender_amount', 2000);
        $response->assertJsonPath('data.change_due', 1000);
        $response->assertJsonPath('data.can_post', true);
        $response->assertJsonPath('data.can_edit', true);
        $this->assertIsString($response->json('data.payment_number'));
        $this->assertStringStartsWith('RCPT-', $response->json('data.payment_number'));
        $this->assertNotNull($response->json('data.created_by_user_id'));
    }

    public function test_update_and_delete_are_allowed_only_while_pending(): void
    {
        $document = $this->postedDocument();
        $payment = $this->createPayment($document['id'], ['amount' => 1000]);

        $this->authCompany()
            ->putJson('/api/company/sales/sales-payments/'.$payment['id'], ['amount' => 1500])
            ->assertOk()
            ->assertJsonPath('data.amount', 1500);

        $this->authCompany()
            ->postJson('/api/company/sales/sales-payments/'.$payment['id'].'/post')
            ->assertOk();

        $this->authCompany()
            ->putJson('/api/company/sales/sales-payments/'.$payment['id'], ['amount' => 1200])
            ->assertStatus(422);

        $this->authCompany()
            ->deleteJson('/api/company/sales/sales-payments/'.$payment['id'])
            ->assertStatus(422);

        $pending = $this->createPayment($document['id'], ['amount' => 500]);

        $this->authCompany()
            ->deleteJson('/api/company/sales/sales-payments/'.$pending['id'])
            ->assertNoContent();

        $this->assertSame(0, DB::connection('company')->table('sales_payments')
            ->where('id', $pending['id'])
            ->count());
    }

    public function test_post_builds_balanced_receipt_voucher_and_updates_document(): void
    {
        $document = $this->postedDocument();
        $payment = $this->createPayment($document['id'], [
            'amount' => 1000,
            'tender_amount' => 2000,
        ]);

        $response = $this->authCompany()
            ->postJson('/api/company/sales/sales-payments/'.$payment['id'].'/post')
            ->assertOk();

        $response->assertJsonPath('data.payment_status', 'completed');
        $response->assertJsonPath('data.document.amount_paid', 1000);
        $response->assertJsonPath('data.document.balance_due', 2390);
        $this->assertNotNull($response->json('data.processed_at'));

        $vouchers = DB::connection('company')->table('vouchers')
            ->where('source_type', 'sales_payment')
            ->where('source_id', $payment['id'])
            ->get();

        $this->assertCount(1, $vouchers);

        $details = DB::connection('company')->table('voucher_details')
            ->where('voucher_id', $vouchers->first()->id)
            ->get();

        $debit = (int) $details->where('type', 'D')->sum('amount');
        $credit = (int) $details->where('type', 'C')->sum('amount');

        $this->assertSame(1000, $debit);
        $this->assertSame($debit, $credit);
        $this->assertSame(1000, (int) $details
            ->where('type', 'D')
            ->where('company_account_id', $this->cashAccountId)
            ->sum('amount'));
        $this->assertSame(1000, (int) $details
            ->where('type', 'C')
            ->where('company_account_id', $this->fixtures['customer_id'])
            ->sum('amount'));

        $row = DB::connection('company')->table('sales_documents')->where('id', $document['id'])->first();
        $this->assertSame(1000, (int) $row->amount_paid);
        $this->assertSame(1000, (int) $row->paid_amount);
        $this->assertSame(2390, (int) $row->balance_due);
    }

    public function test_non_cash_payment_is_settled(): void
    {
        $document = $this->postedDocument();
        $payment = $this->createPayment($document['id'], [
            'amount' => 1000,
            'payment_type' => 'card',
        ]);

        $this->authCompany()
            ->postJson('/api/company/sales/sales-payments/'.$payment['id'].'/post')
            ->assertOk()
            ->assertJsonPath('data.payment_status', 'settled');
    }

    public function test_over_payment_is_blocked_on_create(): void
    {
        $document = $this->postedDocument();

        $this->authCompany()
            ->postJson('/api/company/sales/sales-payments', $this->paymentPayload($document['id'], [
                'amount' => (int) $document['total_amount'] + 1,
            ]))
            ->assertStatus(422);
    }

    public function test_over_payment_is_blocked_on_post(): void
    {
        $document = $this->postedDocument();
        $first = $this->createPayment($document['id'], ['amount' => 3000]);
        $second = $this->createPayment($document['id'], ['amount' => 1000]);

        $this->authCompany()
            ->postJson('/api/company/sales/sales-payments/'.$first['id'].'/post')
            ->assertOk();

        $this->authCompany()
            ->postJson('/api/company/sales/sales-payments/'.$second['id'].'/post')
            ->assertStatus(422);

        $row = DB::connection('company')->table('sales_documents')->where('id', $document['id'])->first();
        $this->assertSame(3000, (int) $row->amount_paid);
        $this->assertSame(390, (int) $row->balance_due);
    }

    public function test_post_is_idempotent(): void
    {
        $document = $this->postedDocument();
        $payment = $this->createPayment($document['id'], ['amount' => 1000]);

        $this->authCompany()
            ->postJson('/api/company/sales/sales-payments/'.$payment['id'].'/post')
            ->assertOk();

        $this->authCompany()
            ->postJson('/api/company/sales/sales-payments/'.$payment['id'].'/post')
            ->assertOk()
            ->assertJsonPath('data.payment_status', 'completed');

        $this->assertSame(1, DB::connection('company')->table('vouchers')
            ->where('source_type', 'sales_payment')
            ->where('source_id', $payment['id'])
            ->count());

        $row = DB::connection('company')->table('sales_documents')->where('id', $document['id'])->first();
        $this->assertSame(1000, (int) $row->amount_paid);
    }

    public function test_cancel_reverses_voucher_and_restores_document(): void
    {
        $document = $this->postedDocument();
        $payment = $this->createPayment($document['id'], ['amount' => 1000]);

        $this->authCompany()
            ->postJson('/api/company/sales/sales-payments/'.$payment['id'].'/post')
            ->assertOk();

        $response = $this->authCompany()
            ->postJson('/api/company/sales/sales-payments/'.$payment['id'].'/cancel', [
                'cancellation_reason' => 'Cheque bounced',
            ])
            ->assertOk();

        $response->assertJsonPath('data.payment_status', 'cancelled');
        $response->assertJsonPath('data.can_cancel', false);

        $reversals = DB::connection('company')->table('vouchers')
            ->where('source_type', 'sales_payment_cancellation')
            ->where('source_id', $payment['id'])
            ->get();

        $this->assertCount(1, $reversals);

        $details = DB::connection('company')->table('voucher_details')
            ->where('voucher_id', $reversals->first()->id)
            ->get();

        $this->assertSame(
            (int) $details->where('type', 'D')->sum('amount'),
            (int) $details->where('type', 'C')->sum('amount'),
        );

        $row = DB::connection('company')->table('sales_documents')->where('id', $document['id'])->first();
        $this->assertSame(0, (int) $row->amount_paid);
        $this->assertSame(3390, (int) $row->balance_due);

        // A second cancel posts nothing new.
        $this->authCompany()
            ->postJson('/api/company/sales/sales-payments/'.$payment['id'].'/cancel')
            ->assertOk()
            ->assertJsonPath('data.payment_status', 'cancelled');

        $this->assertSame(1, DB::connection('company')->table('vouchers')
            ->where('source_type', 'sales_payment_cancellation')
            ->where('source_id', $payment['id'])
            ->count());
    }

    public function test_cancel_pending_payment_posts_no_voucher(): void
    {
        $document = $this->postedDocument();
        $payment = $this->createPayment($document['id'], ['amount' => 1000]);

        $this->authCompany()
            ->postJson('/api/company/sales/sales-payments/'.$payment['id'].'/cancel')
            ->assertOk()
            ->assertJsonPath('data.payment_status', 'cancelled');

        $this->assertSame(0, DB::connection('company')->table('vouchers')
            ->whereIn('source_type', ['sales_payment', 'sales_payment_cancellation'])
            ->where('source_id', $payment['id'])
            ->count());

        $row = DB::connection('company')->table('sales_documents')->where('id', $document['id'])->first();
        $this->assertSame(0, (int) $row->amount_paid);
    }

    public function test_index_requires_view_permission(): void
    {
        $this->withinTenant(function (): void {
            $this->managementUser->revokePermissionTo('sales_payment:view');
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->authCompany()
            ->getJson('/api/company/sales/sales-payments')
            ->assertForbidden();
    }

    public function test_post_requires_post_permission(): void
    {
        $document = $this->postedDocument();
        $payment = $this->createPayment($document['id'], ['amount' => 1000]);

        $this->withinTenant(function (): void {
            $this->managementUser->revokePermissionTo('sales_payment:post');
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        // Passport's token guard caches the authenticated user between requests
        // in-process, so drop the cached instance or the revoked permission lingers.
        app('auth')->forgetGuards();

        $this->authCompany()
            ->postJson('/api/company/sales/sales-payments/'.$payment['id'].'/post')
            ->assertForbidden();
    }

    /**
     * Seed a cash company account + cash payment method mapped to it.
     */
    private function seedPaymentFixtures(): void
    {
        $this->withinTenant(function (): void {
            $company = DB::connection('company');

            $this->cashAccountId = (int) $company->table('company_accounts')->insertGetId([
                'account_id' => crc32('CASH'),
                'code' => 'CASH',
                'alias' => 'Cash Account',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->paymentMethodId = (int) $company->table('payment_methods')->insertGetId([
                'name' => 'Cash',
                'code' => 'cash',
                'category' => 'cash',
                'company_account_id' => $this->cashAccountId,
                'is_system' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function documentPayload(array $overrides = []): array
    {
        return array_merge([
            'sales_document_type_id' => $this->fixtures['sales_document_type_id'],
            'branch_id' => $this->fixtures['branch_id'],
            'customer_id' => $this->fixtures['customer_id'],
            'account_id' => $this->fixtures['revenue_account_id'],
            'document_date' => now()->toDateString(),
            'payment_terms' => 'cash',
            'items' => [
                [
                    'item_id' => $this->fixtures['item_id'],
                    'item_unit_id' => $this->fixtures['item_unit_id'],
                    'quantity' => 3,
                    'unit_price' => 1000,
                    'discount_type' => 'percentage',
                    'discount_percent' => 0,
                    'tax_percent' => 13,
                ],
            ],
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    private function postedDocument(array $overrides = []): array
    {
        $created = $this->authCompany()
            ->postJson('/api/company/sales/sales-documents', $this->documentPayload($overrides))
            ->assertCreated()
            ->json('data');

        return $this->authCompany()
            ->postJson('/api/company/sales/sales-documents/'.$created['id'].'/post')
            ->assertOk()
            ->json('data');
    }

    /**
     * @return array<string, mixed>
     */
    private function paymentPayload(int $documentId, array $overrides = []): array
    {
        return array_merge([
            'sales_document_id' => $documentId,
            'payment_method_id' => $this->paymentMethodId,
            'payment_date' => now()->toDateString(),
            'payment_type' => 'cash',
            'amount' => 1000,
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    private function createPayment(int $documentId, array $overrides = []): array
    {
        return $this->authCompany()
            ->postJson('/api/company/sales/sales-payments', $this->paymentPayload($documentId, $overrides))
            ->assertCreated()
            ->json('data');
    }
}
