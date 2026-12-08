<?php

declare(strict_types=1);

namespace Tests\Feature\Sales;

use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * Sales returns / credit notes (company tier): GET /returnable-lines and
 * POST /return.
 *
 * Asserts the quantity cap keys on the parent line, the credit note is a
 * posted child linked by `parent_document_id`, its reversal voucher balances,
 * stock is restored at the original per-line cost, and the parent line's
 * `quantity_returned` is incremented.
 */
class SalesReturnApiTest extends TenantTestCase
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

    public function test_returnable_lines_report_remaining_quantity(): void
    {
        $document = $this->postedDocument();

        $lines = $this->authCompany()
            ->getJson('/api/company/sales/sales-documents/'.$document['id'].'/returnable-lines')
            ->assertOk()
            ->json('data');

        $this->assertCount(1, $lines);
        $this->assertSame($document['items'][0]['id'], $lines[0]['sales_document_item_id']);
        $this->assertSame(3.0, (float) $lines[0]['quantity']);
        $this->assertSame(0.0, (float) $lines[0]['quantity_returned']);
        $this->assertSame(3.0, (float) $lines[0]['returnable_quantity']);
        $this->assertSame(100, $lines[0]['unit_cost']);
    }

    public function test_over_return_is_rejected(): void
    {
        $document = $this->postedDocument();

        $this->authCompany()
            ->postJson('/api/company/sales/sales-documents/'.$document['id'].'/return', [
                'items' => [
                    [
                        'sales_document_item_id' => $document['items'][0]['id'],
                        'quantity' => 4,
                    ],
                ],
            ])
            ->assertStatus(422);
    }

    public function test_return_creates_posted_credit_note_and_increments_returned(): void
    {
        $document = $this->postedDocument();

        $response = $this->authCompany()
            ->postJson('/api/company/sales/sales-documents/'.$document['id'].'/return', [
                'items' => [
                    [
                        'sales_document_item_id' => $document['items'][0]['id'],
                        'quantity' => 2,
                    ],
                ],
                'return_date' => now()->toDateString(),
                'notes' => 'Damaged in transit',
            ])
            ->assertCreated();

        $response->assertJsonPath('data.parent_document_id', $document['id']);
        $response->assertJsonPath('data.is_return', true);
        $response->assertJsonPath('data.document_status', 'posted');
        $response->assertJsonPath('data.subtotal', 2000);
        $response->assertJsonPath('data.tax_amount', 260);
        $response->assertJsonPath('data.total_amount', 2260);

        $creditNoteId = (int) $response->json('data.id');

        $vouchers = DB::connection('company')->table('vouchers')
            ->where('source_type', 'sales_document_return')
            ->where('source_id', $creditNoteId)
            ->get();

        $this->assertCount(1, $vouchers);

        $details = DB::connection('company')->table('voucher_details')
            ->where('voucher_id', $vouchers->first()->id)
            ->get();

        $debit = (int) $details->where('type', 'D')->sum('amount');
        $credit = (int) $details->where('type', 'C')->sum('amount');

        $this->assertSame(2260, $debit);
        $this->assertSame(2260, $credit);
        $this->assertSame(2000, (int) $details
            ->where('type', 'D')
            ->where('company_account_id', $this->fixtures['revenue_account_id'])
            ->sum('amount'));
        $this->assertSame(260, (int) $details
            ->where('type', 'D')
            ->where('company_account_id', $this->fixtures['output_vat_account_id'])
            ->sum('amount'));
        $this->assertSame(2260, (int) $details
            ->where('type', 'C')
            ->where('company_account_id', $this->fixtures['customer_id'])
            ->sum('amount'));

        $stock = DB::connection('company')->table('stock_transactions as st')
            ->join('stock_transaction_types as t', 't.id', '=', 'st.stock_transaction_type_id')
            ->where('st.reference_type', 'sales_document_return')
            ->where('st.reference_id', $creditNoteId)
            ->select('st.*', 't.code as type_code')
            ->get();

        $this->assertCount(1, $stock);
        $this->assertSame('sale_return_in', $stock->first()->type_code);
        $this->assertSame('2.000', number_format((float) $stock->first()->quantity_in, 3, '.', ''));
        $this->assertSame(100, (int) $stock->first()->unit_cost);

        $parentItems = $this->authCompany()
            ->getJson('/api/company/sales/sales-documents/'.$document['id'])
            ->assertOk()
            ->json('data.items');

        $this->assertSame(2.0, (float) $parentItems[0]['quantity_returned']);

        $remaining = $this->authCompany()
            ->getJson('/api/company/sales/sales-documents/'.$document['id'].'/returnable-lines')
            ->assertOk()
            ->json('data');

        $this->assertSame(1.0, (float) $remaining[0]['returnable_quantity']);
    }

    /**
     * @return array<string, mixed>
     */
    private function documentPayload(): array
    {
        return [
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
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function postedDocument(): array
    {
        $document = $this->authCompany()
            ->postJson('/api/company/sales/sales-documents', $this->documentPayload())
            ->assertCreated()
            ->json('data');

        return $this->authCompany()
            ->postJson('/api/company/sales/sales-documents/'.$document['id'].'/post')
            ->assertOk()
            ->json('data');
    }
}
