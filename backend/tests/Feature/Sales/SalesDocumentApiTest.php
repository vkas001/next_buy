<?php

declare(strict_types=1);

namespace Tests\Feature\Sales;

use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * Sales document API (company tier) under
 * api/company/sales/sales-documents.
 *
 * Covers server-authoritative total computation (client totals ignored),
 * draft-only update/delete, full line replacement, and the non-consuming
 * next-number preview.
 */
class SalesDocumentApiTest extends TenantTestCase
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
        $this->fixtures = $this->seedSalesFixtures();
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_creation_recomputes_totals_ignoring_client_values(): void
    {
        $payload = $this->documentPayload();
        // Client-supplied totals/status/number/flags must never be trusted (D6).
        $payload['subtotal'] = 999999;
        $payload['tax_amount'] = 999999;
        $payload['discount_amount'] = 999999;
        $payload['total_amount'] = 999999;
        $payload['document_status'] = 'posted';
        $payload['document_number'] = 'HACK-1';
        $payload['created_by_user_id'] = 999999;
        $payload['is_stock_deducted'] = true;

        $response = $this->authCompany()
            ->postJson('/api/company/sales/sales-documents', $payload)
            ->assertCreated();

        $response->assertJsonPath('data.document_status', 'draft');
        $this->assertNotSame('HACK-1', $response->json('data.document_number'));
        $this->assertNotEmpty($response->json('data.document_number'));
        $response->assertJsonPath('data.created_by_user_id', $this->managementUser->id);

        // Line 1: 3×1000 = 3000, 13% tax = 390 -> 3390.
        // Line 2: 2×2000 = 4000, fixed discount 50 -> 3950.
        // Header: subtotal 7000, discount 50, tax 390, total 7340.
        $response->assertJsonPath('data.subtotal', 7000);
        $response->assertJsonPath('data.discount_amount', 50);
        $response->assertJsonPath('data.tax_amount', 390);
        $response->assertJsonPath('data.total_amount', 7340);

        $items = $response->json('data.items');
        $this->assertCount(2, $items);
        $this->assertSame(3000, $items[0]['subtotal']);
        $this->assertSame(0, $items[0]['discount_amount']);
        $this->assertSame(390, $items[0]['tax_amount']);
        $this->assertSame(3390, $items[0]['total_amount']);
        $this->assertSame(4000, $items[1]['subtotal']);
        $this->assertSame(50, $items[1]['discount_amount']);
        $this->assertSame(3950, $items[1]['total_amount']);
    }

    public function test_update_replaces_items_and_recomputes_totals(): void
    {
        $document = $this->createDocument();

        $response = $this->authCompany()->putJson(
            '/api/company/sales/sales-documents/'.$document['id'],
            [
                'document_date' => now()->toDateString(),
                'subtotal' => 1,
                'total_amount' => 1,
                'items' => [
                    [
                        'item_id' => $this->fixtures['item_id'],
                        'item_unit_id' => $this->fixtures['item_unit_id'],
                        'quantity' => 5,
                        'unit_price' => 100,
                        'tax_percent' => 0,
                    ],
                ],
            ]
        );

        $response->assertOk()
            ->assertJsonPath('data.subtotal', 500)
            ->assertJsonPath('data.discount_amount', 0)
            ->assertJsonPath('data.tax_amount', 0)
            ->assertJsonPath('data.total_amount', 500);

        $items = $response->json('data.items');
        $this->assertCount(1, $items);
        $this->assertSame(500, $items[0]['subtotal']);
        $this->assertSame(500, $items[0]['total_amount']);
    }

    public function test_sundries_are_persisted_and_included_in_the_total(): void
    {
        $payload = $this->documentPayload();
        $payload['sundries'] = [
            ['label' => 'Freight', 'nature' => 'addition', 'amount' => 200],
            ['label' => 'Loyalty discount', 'nature' => 'deduction', 'amount' => 50],
        ];

        $response = $this->authCompany()
            ->postJson('/api/company/sales/sales-documents', $payload)
            ->assertCreated();

        // 7000 − 50 + 390 + (200 − 50) = 7490.
        $response->assertJsonPath('data.bill_sundry_amount', 150)
            ->assertJsonPath('data.total_amount', 7490);

        $rows = DB::connection('company')->table('bill_sundries')
            ->where('document_id', $response->json('data.id'))
            ->get();

        $this->assertCount(2, $rows);
        $this->assertSame(
            150,
            (int) $rows->where('nature', 'addition')->sum('amount')
                - (int) $rows->where('nature', 'deduction')->sum('amount'),
        );
    }

    public function test_convert_creates_a_linked_draft_of_the_target_type(): void
    {
        $source = $this->createDocument();

        $response = $this->authCompany()->postJson(
            '/api/company/sales/sales-documents/'.$source['id'].'/convert',
            ['sales_document_type_id' => $this->fixtures['order_type_id']],
        );

        $response->assertOk()
            ->assertJsonPath('data.document_status', 'draft')
            ->assertJsonPath('data.parent_document_id', $source['id'])
            ->assertJsonPath('data.sales_document_type_id', $this->fixtures['order_type_id']);

        $this->assertCount(count($source['items']), $response->json('data.items'));
    }

    public function test_update_and_delete_are_rejected_for_non_draft(): void
    {
        $document = $this->createDocument();

        $company = DB::connection('company');

        $company->table('sales_documents')->where('id', $document['id'])
            ->update(['document_status' => 'posted']);

        $this->authCompany()->putJson('/api/company/sales/sales-documents/'.$document['id'], $this->documentPayload())
            ->assertStatus(422)
            ->assertJsonValidationErrors('document_status');

        $this->authCompany()->deleteJson('/api/company/sales/sales-documents/'.$document['id'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('document_status');

        $company->table('sales_documents')->where('id', $document['id'])
            ->update(['document_status' => 'cancelled']);

        $this->authCompany()->deleteJson('/api/company/sales/sales-documents/'.$document['id'])
            ->assertStatus(422);
    }

    public function test_destroy_is_allowed_for_draft(): void
    {
        $document = $this->createDocument();

        $this->authCompany()->deleteJson('/api/company/sales/sales-documents/'.$document['id'])
            ->assertNoContent();

        $this->authCompany()->getJson('/api/company/sales/sales-documents/'.$document['id'])
            ->assertNotFound();
    }

    public function test_next_number_preview_does_not_consume(): void
    {
        $first = $this->createDocument();

        $preview = $this->authCompany()
            ->getJson('/api/company/sales/sales-documents/'.$first['id'].'/next-number')
            ->assertOk()
            ->json('data.document_number');

        $this->assertNotEmpty($preview);

        // Calling it again returns the same number — nothing was consumed.
        $this->authCompany()
            ->getJson('/api/company/sales/sales-documents/'.$first['id'].'/next-number')
            ->assertOk()
            ->assertJsonPath('data.document_number', $preview);

        // The next real allocation is exactly the previewed number.
        $second = $this->createDocument();
        $this->assertSame($preview, $second['document_number']);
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
                [
                    'item_id' => $this->fixtures['item_id'],
                    'item_unit_id' => $this->fixtures['item_unit_id'],
                    'quantity' => 2,
                    'unit_price' => 2000,
                    'discount_type' => 'fixed',
                    'discount_amount' => 50,
                    'tax_percent' => 0,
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
     * Seed the minimum reference data a sales document needs: a customer
     * company account, branch, item type, item, item unit and sales document
     * type — all in the company database.
     *
     * @return array<string, int>
     */
    private function seedSalesFixtures(): array
    {
        $ids = [];

        $this->withinTenant(function () use (&$ids): void {
            $company = DB::connection('company');

            // Idempotent: a stale sqlite company file can survive a Windows
            // handle and still hold a previous run's seeded branch.
            $existingBranchId = $company->table('branches')->where('code', 'MAIN')->value('id');

            $ids['branch_id'] = $existingBranchId !== null
                ? (int) $existingBranchId
                : (int) $company->table('branches')->insertGetId([
                    'name' => 'Main Branch',
                    'code' => 'MAIN',
                    'is_active' => true,
                    'is_main' => true,
                    'is_warehouse' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

            $ids['customer_id'] = (int) $company->table('company_accounts')->insertGetId([
                'account_id' => 1,
                'code' => 'CUST-001',
                'alias' => 'cust_001',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $ids['item_type_id'] = (int) $company->table('item_types')->insertGetId([
                'name' => 'Simple',
                'slug' => 'simple',
                'code' => 'SIMPLE',
                'track_inventory' => true,
                'is_physical' => true,
                'pricing_type' => 'simple',
                'is_active' => true,
                'sort_order' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $ids['item_id'] = (int) $company->table('items')->insertGetId([
                'name' => 'Test Widget',
                'slug' => 'test-widget',
                'code' => 'WID-001',
                'item_type_id' => $ids['item_type_id'],
                'track_inventory' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $ids['item_unit_id'] = (int) $company->table('item_units')->insertGetId([
                'item_id' => $ids['item_id'],
                'name' => 'Piece',
                'short_name' => 'pc',
                'conversion_factor' => 1,
                'is_main' => true,
                'is_active' => true,
                'category' => 'count',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $ids['sales_document_type_id'] = (int) $company->table('sales_document_types')->insertGetId([
                'name' => 'Tax Invoice',
                'code' => 'tax_invoice',
                'alias' => 'INV',
                'is_default' => true,
                'is_system' => false,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $ids['order_type_id'] = (int) $company->table('sales_document_types')->insertGetId([
                'name' => 'Sales Order',
                'code' => 'sales_order',
                'alias' => 'SO',
                'is_default' => false,
                'is_system' => false,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return $ids;
    }
}
