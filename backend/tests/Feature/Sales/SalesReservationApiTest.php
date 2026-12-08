<?php

declare(strict_types=1);

namespace Tests\Feature\Sales;

use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * Reservation wiring (audit B4): a stock-reserving sales document type holds
 * stock while draft and consumes the reservation when it posts.
 */
class SalesReservationApiTest extends TenantTestCase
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

    public function test_reserving_document_holds_stock_then_consumes_on_post(): void
    {
        DB::connection('company')->table('sales_document_types')
            ->where('id', $this->fixtures['sales_document_type_id'])
            ->update(['reserve_stock' => true]);

        $response = $this->authCompany()->postJson('/api/company/sales/sales-documents', [
            'sales_document_type_id' => $this->fixtures['sales_document_type_id'],
            'branch_id' => $this->fixtures['branch_id'],
            'customer_id' => $this->fixtures['customer_id'],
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
        ])->assertCreated();

        $id = (int) $response->json('data.id');

        $this->assertTrue((bool) DB::connection('company')->table('sales_documents')
            ->where('id', $id)->value('is_stock_reserved'));
        $this->assertSame(3.0, $this->master('reserved_quantity'));
        $this->assertSame(47.0, $this->master('available_quantity'));

        $this->authCompany()
            ->postJson('/api/company/sales/sales-documents/'.$id.'/post')
            ->assertOk();

        $this->assertFalse((bool) DB::connection('company')->table('sales_documents')
            ->where('id', $id)->value('is_stock_reserved'));
        $this->assertSame(0.0, $this->master('reserved_quantity'));
        $this->assertSame(47.0, $this->master('current_quantity'));
        $this->assertSame(47.0, $this->master('available_quantity'));
    }

    private function master(string $column): float
    {
        return (float) DB::connection('company')->table('stock_masters')
            ->where('branch_id', $this->fixtures['branch_id'])
            ->where('item_id', $this->fixtures['item_id'])
            ->where('item_unit_id', $this->fixtures['item_unit_id'])
            ->value($column);
    }
}
