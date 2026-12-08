<?php

declare(strict_types=1);

namespace Tests\Feature\Sales;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * Sales posting pipeline (company tier): POST /post and POST /cancel.
 *
 * Asserts the single server-side path produces a balanced voucher and a
 * `sale_out` movement, marks the document/lines posted, is idempotent, and
 * that cancellation reverses the ledger and restores stock at the stored
 * per-line cost.
 */
class SalesPostingApiTest extends TenantTestCase
{
    use InteractsWithSalesCompany;

    /** @var array<string, int> */
    private array $fixtures;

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
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_post_creates_balanced_voucher_and_one_sale_out_and_marks_lines_delivered(): void
    {
        $document = $this->createDocument();
        $documentId = $document['id'];

        $response = $this->authCompany()
            ->postJson('/api/company/sales/sales-documents/'.$documentId.'/post')
            ->assertOk();

        $response->assertJsonPath('data.document_status', 'posted');
        $response->assertJsonPath('data.is_stock_deducted', true);
        $response->assertJsonPath('data.is_accounting_posted', true);
        $this->assertNotNull($response->json('data.posted_at'));
        $this->assertNotNull($response->json('data.voucher_id'));
        $response->assertJsonPath('data.can_cancel', true);
        $response->assertJsonPath('data.items.0.status', 'delivered');
        $response->assertJsonPath('data.items.0.unit_cost', 100);

        $vouchers = DB::connection('company')->table('vouchers')
            ->where('source_type', 'sales_document')
            ->where('source_id', $documentId)
            ->get();

        $this->assertCount(1, $vouchers);

        $details = DB::connection('company')->table('voucher_details')
            ->where('voucher_id', $vouchers->first()->id)
            ->get();

        $debit = (int) $details->where('type', 'D')->sum('amount');
        $credit = (int) $details->where('type', 'C')->sum('amount');

        // Total 3390 + COGS 300 = 3690 DR; revenue 3000 + VAT 390 + inventory 300 CR.
        $this->assertSame(3690, $debit);
        $this->assertSame(3690, $credit);

        $this->assertSame(3390, (int) $details
            ->where('type', 'D')
            ->where('company_account_id', $this->fixtures['customer_id'])
            ->sum('amount'));
        $this->assertSame(3000, (int) $details
            ->where('type', 'C')
            ->where('company_account_id', $this->fixtures['revenue_account_id'])
            ->sum('amount'));
        $this->assertSame(390, (int) $details
            ->where('type', 'C')
            ->where('company_account_id', $this->fixtures['output_vat_account_id'])
            ->sum('amount'));

        $stock = $this->stockTransactions('sales_document', (int) $documentId);

        $this->assertCount(1, $stock);
        $this->assertSame('sale_out', $stock->first()->type_code);
        $this->assertSame('3.000', number_format((float) $stock->first()->quantity_out, 3, '.', ''));
        $this->assertSame(100, (int) $stock->first()->unit_cost);
    }

    public function test_second_post_is_idempotent(): void
    {
        $document = $this->createDocument();
        $documentId = $document['id'];

        $this->authCompany()
            ->postJson('/api/company/sales/sales-documents/'.$documentId.'/post')
            ->assertOk();

        $this->authCompany()
            ->postJson('/api/company/sales/sales-documents/'.$documentId.'/post')
            ->assertOk()
            ->assertJsonPath('data.document_status', 'posted');

        $voucherCount = DB::connection('company')->table('vouchers')
            ->where('source_type', 'sales_document')
            ->where('source_id', $documentId)
            ->count();

        $this->assertSame(1, $voucherCount);
        $this->assertCount(1, $this->stockTransactions('sales_document', (int) $documentId));
    }

    public function test_cancel_reverses_voucher_and_restores_stock(): void
    {
        $document = $this->createDocument();
        $documentId = $document['id'];

        $this->authCompany()
            ->postJson('/api/company/sales/sales-documents/'.$documentId.'/post')
            ->assertOk();

        $response = $this->authCompany()
            ->postJson('/api/company/sales/sales-documents/'.$documentId.'/cancel', [
                'cancellation_reason' => 'Customer returned the goods',
            ])
            ->assertOk();

        $response->assertJsonPath('data.document_status', 'cancelled');
        $response->assertJsonPath('data.cancellation_reason', 'Customer returned the goods');
        $response->assertJsonPath('data.can_cancel', false);
        $this->assertNotNull($response->json('data.cancelled_at'));

        $vouchers = DB::connection('company')->table('vouchers')
            ->where('source_type', 'sales_document_cancellation')
            ->where('source_id', $documentId)
            ->get();

        $this->assertCount(1, $vouchers);

        $details = DB::connection('company')->table('voucher_details')
            ->where('voucher_id', $vouchers->first()->id)
            ->get();

        $this->assertSame(
            (int) $details->where('type', 'D')->sum('amount'),
            (int) $details->where('type', 'C')->sum('amount'),
        );

        $stock = $this->stockTransactions('sales_document_cancellation', (int) $documentId);

        $this->assertCount(1, $stock);
        $this->assertSame('sale_return_in', $stock->first()->type_code);
        $this->assertSame('3.000', number_format((float) $stock->first()->quantity_in, 3, '.', ''));
        $this->assertSame(100, (int) $stock->first()->unit_cost);

        // Idempotent: a second cancel posts nothing new.
        $this->authCompany()
            ->postJson('/api/company/sales/sales-documents/'.$documentId.'/cancel')
            ->assertOk()
            ->assertJsonPath('data.document_status', 'cancelled');

        $this->assertSame(1, DB::connection('company')->table('vouchers')
            ->where('source_type', 'sales_document_cancellation')
            ->where('source_id', $documentId)
            ->count());
        $this->assertCount(1, $this->stockTransactions('sales_document_cancellation', (int) $documentId));
    }

    public function test_post_without_customer_account_is_rejected(): void
    {
        $document = $this->createDocument(['customer_id' => null]);

        $this->authCompany()
            ->postJson('/api/company/sales/sales-documents/'.$document['id'].'/post')
            ->assertStatus(422)
            ->assertJsonPath(
                'message',
                'No customer receivable account could be resolved for this sales document.'
            );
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
    private function createDocument(array $overrides = []): array
    {
        return $this->authCompany()
            ->postJson('/api/company/sales/sales-documents', $this->documentPayload($overrides))
            ->assertCreated()
            ->json('data');
    }

    /**
     * @return Collection<int, \stdClass>
     */
    private function stockTransactions(string $referenceType, int $referenceId)
    {
        return DB::connection('company')->table('stock_transactions as st')
            ->join('stock_transaction_types as t', 't.id', '=', 'st.stock_transaction_type_id')
            ->where('st.reference_type', $referenceType)
            ->where('st.reference_id', $referenceId)
            ->select('st.*', 't.code as type_code')
            ->get();
    }
}
