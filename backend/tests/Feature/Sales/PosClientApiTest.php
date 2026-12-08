<?php

declare(strict_types=1);

namespace Tests\Feature\Sales;

use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * D18 — external POS client contract: the sellable menu and receipt/print
 * rendering (idempotent enqueue).
 */
class PosClientApiTest extends TenantTestCase
{
    use InteractsWithSalesCompany;

    private array $fixtures;

    private array $pos;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installSalesModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);

        $this->fixtures = $this->seedSalesPostingFixtures();
        $this->pos = $this->seedPosFixtures($this->fixtures);
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_capabilities_probe(): void
    {
        $this->authCompany()->getJson('/api/company/sales/pos/capabilities')
            ->assertOk()
            ->assertJsonPath('data.menu', true)
            ->assertJsonPath('data.server_authoritative_totals', true);
    }

    public function test_menu_returns_sellable_items_with_server_prices(): void
    {
        // Give the seeded item an active price.
        $this->withinCompany(function (): void {
            $db = DB::connection('company');
            $tierId = (int) $db->table('price_tiers')->insertGetId([
                'name' => 'Retail', 'code' => 'RETAIL', 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $db->table('item_prices')->insert([
                'item_id' => $this->fixtures['item_id'],
                'price_tier_id' => $tierId,
                'sale_price' => 25000,
                'mrp' => 30000,
                'is_active' => true,
                'created_by_user_id' => $this->managementUser->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        $response = $this->authCompany()->getJson('/api/company/sales/pos/menu');
        $response->assertOk();

        $items = collect($response->json('data.items'));
        $widget = $items->firstWhere('item_id', $this->fixtures['item_id']);

        $this->assertNotNull($widget);
        $this->assertSame(25000, $widget['sale_price_minor']);
    }

    public function test_menu_exposes_the_main_item_unit_required_by_the_sale_request(): void
    {
        $response = $this->authCompany()->getJson('/api/company/sales/pos/menu');
        $response->assertOk();

        $entry = collect($response->json('data.items'))
            ->firstWhere('item_id', $this->fixtures['item_id']);

        $this->assertNotNull($entry);

        // `items[].item_unit_id` is REQUIRED by StoreSalesDocumentRequest, so
        // the menu must carry the item's active main unit.
        $this->assertSame($this->fixtures['item_unit_id'], $entry['item_unit_id']);
        $this->assertSame('Piece', $entry['unit_name']);
        $this->assertSame('pc', $entry['unit_short_name']);
    }

    public function test_menu_omits_items_with_no_active_main_unit(): void
    {
        $this->withinCompany(function (): void {
            DB::connection('company')->table('item_units')
                ->where('id', $this->fixtures['item_unit_id'])
                ->update(['is_active' => false]);
        });

        $response = $this->authCompany()->getJson('/api/company/sales/pos/menu');
        $response->assertOk();

        $this->assertNull(
            collect($response->json('data.items'))->firstWhere('item_id', $this->fixtures['item_id']),
            'An item with no active main unit cannot be submitted at checkout, so it must not be offered.'
        );
    }

    public function test_receipt_print_is_idempotent(): void
    {
        $documentId = $this->seedDraftDocument();

        $payload = [
            'terminal_id' => $this->pos['terminal_id'],
            'idempotency_key' => 'pos-print-1',
        ];

        $first = $this->authCompany()->postJson("/api/company/sales/pos/documents/{$documentId}/print", $payload);
        $first->assertCreated();
        $this->assertStringContainsString('receipt', strtolower((string) $first->json('data.content')));

        $second = $this->authCompany()->postJson("/api/company/sales/pos/documents/{$documentId}/print", $payload);
        $second->assertOk();
        $this->assertSame($first->json('data.id'), $second->json('data.id'));
    }

    private function seedDraftDocument(): int
    {
        return $this->withinCompany(function (): int {
            return (int) DB::connection('company')->table('sales_documents')->insertGetId([
                'fiscal_year_id' => null,
                'branch_id' => $this->fixtures['branch_id'],
                'document_number' => 'INV-POS-1',
                'sales_document_type_id' => $this->fixtures['sales_document_type_id'],
                'document_status' => 'draft',
                'document_date' => '2026-01-15',
                'subtotal' => 25000,
                'total_amount' => 25000,
                'created_by_user_id' => $this->managementUser->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    private function withinCompany(callable $callback): mixed
    {
        return $this->withinTenant(function () use ($callback): mixed {
            config(['tenant.company_id' => $this->company->id]);

            return $callback();
        });
    }
}
