<?php

declare(strict_types=1);

namespace Tests\Feature\Bar;

use Ibiz\Modules\Masters\Database\Seeders\NumberingTypeSeeder;
use Tests\TenantTestCase;

/**
 * Bar vertical (company tier). Exercises api/company/bar/*: table catalog
 * CRUD, tab/order lifecycle, and server-side line/total recomputation.
 */
class BarModuleApiTest extends TenantTestCase
{
    use InteractsWithBarCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installBarModule();
        $this->grantBarPermissions();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);

        $this->withinCompany(fn () => (new NumberingTypeSeeder)->run());
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    private function seedTable(string $code = 'T1'): int
    {
        $response = $this->authCompany()->postJson('/api/company/bar/tables', [
            'name' => 'Table '.$code,
            'code' => $code,
            'area' => 'Main',
            'seats' => 4,
        ]);
        $response->assertCreated();

        return (int) $response->json('data.id');
    }

    public function test_tables_catalog_crud_is_functional(): void
    {
        $id = $this->seedTable('T1');

        $this->authCompany()->getJson('/api/company/bar/tables')
            ->assertOk()
            ->assertJsonFragment(['code' => 'T1']);

        $this->authCompany()->getJson('/api/company/bar/tables/'.$id)
            ->assertOk()
            ->assertJsonFragment(['id' => $id, 'status' => 'free']);

        $this->authCompany()->putJson('/api/company/bar/tables/'.$id, [
            'name' => 'Patio 1',
            'code' => 'T1',
            'seats' => 6,
            'is_active' => true,
        ])->assertOk()->assertJsonFragment(['name' => 'Patio 1', 'seats' => 6]);

        $this->authCompany()->deleteJson('/api/company/bar/tables/'.$id)->assertOk();
    }

    public function test_open_tab_order_lifecycle_recomputes_totals_and_rolls_up_the_tab(): void
    {
        $tableId = $this->seedTable('T1');

        $tab = $this->authCompany()->postJson('/api/company/bar/tabs', [
            'table_id' => $tableId,
            'name' => 'Guest A',
        ]);
        $tab->assertCreated()->assertJsonPath('data.status', 'open');
        $tabId = (int) $tab->json('data.id');

        $this->authCompany()->getJson('/api/company/bar/tables/'.$tableId)
            ->assertOk()
            ->assertJsonPath('data.status', 'occupied');

        $order = $this->authCompany()->postJson('/api/company/bar/orders', [
            'tab_id' => $tabId,
            'type' => 'dine_in',
        ]);
        $order->assertCreated()->assertJsonPath('data.status', 'open');
        $this->assertStringStartsWith('BO', (string) $order->json('data.order_no'));
        $orderId = (int) $order->json('data.id');

        $itemId = $this->seedInventoryItem('BEER-1');

        $this->authCompany()->postJson("/api/company/bar/orders/{$orderId}/lines", [
            'description' => 'Draught beer',
            'quantity' => 2,
            'unit_price_minor' => 1500,
        ])->assertCreated()->assertJsonPath('data.amount_minor', 3000);

        $this->authCompany()->postJson("/api/company/bar/orders/{$orderId}/lines", [
            'item_id' => $itemId,
            'description' => 'Whisky peg',
            'quantity' => '1.500',
            'unit_price_minor' => 1000,
        ])->assertCreated()
            ->assertJsonPath('data.amount_minor', 1500)
            ->assertJsonPath('data.item_id', $itemId);

        $this->authCompany()->getJson("/api/company/bar/orders/{$orderId}")
            ->assertOk()
            ->assertJsonPath('data.total_minor', 4500)
            ->assertJsonCount(2, 'data.lines');

        // The client-supplied total is ignored; the server recomputes it.
        $this->authCompany()->postJson("/api/company/bar/orders/{$orderId}/complete", [
            'total_minor' => 999999,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.total_minor', 4500);

        $this->authCompany()->getJson('/api/company/bar/tabs/'.$tabId)
            ->assertOk()
            ->assertJsonPath('data.total_minor', 4500);

        $this->authCompany()->postJson('/api/company/bar/tabs/'.$tabId.'/close')
            ->assertOk()
            ->assertJsonPath('data.status', 'closed');

        $this->authCompany()->getJson('/api/company/bar/tables/'.$tableId)
            ->assertOk()
            ->assertJsonPath('data.status', 'free');
    }

    public function test_order_lines_can_be_removed_while_the_order_is_open(): void
    {
        $tableId = $this->seedTable('T1');

        $tabId = (int) $this->authCompany()->postJson('/api/company/bar/tabs', [
            'table_id' => $tableId,
            'name' => 'Guest B',
        ])->json('data.id');

        $orderId = (int) $this->authCompany()->postJson('/api/company/bar/orders', [
            'tab_id' => $tabId,
        ])->json('data.id');

        $lineId = (int) $this->authCompany()->postJson("/api/company/bar/orders/{$orderId}/lines", [
            'description' => 'Snack',
            'quantity' => 1,
            'unit_price_minor' => 500,
        ])->json('data.id');

        $this->authCompany()->deleteJson("/api/company/bar/orders/{$orderId}/lines/{$lineId}")
            ->assertOk();

        $this->authCompany()->getJson("/api/company/bar/orders/{$orderId}")
            ->assertOk()
            ->assertJsonPath('data.total_minor', 0);
    }

    public function test_order_line_rejects_an_item_id_that_is_not_an_inventory_item(): void
    {
        $tableId = $this->seedTable('T1');

        $tabId = (int) $this->authCompany()->postJson('/api/company/bar/tabs', [
            'table_id' => $tableId,
            'name' => 'Guest C',
        ])->json('data.id');

        $orderId = (int) $this->authCompany()->postJson('/api/company/bar/orders', [
            'tab_id' => $tabId,
        ])->json('data.id');

        $this->authCompany()->postJson("/api/company/bar/orders/{$orderId}/lines", [
            'item_id' => 999999,
            'description' => 'Mystery drink',
            'quantity' => 1,
            'unit_price_minor' => 500,
        ])->assertStatus(422)->assertJsonValidationErrors('item_id');
    }

    public function test_routes_are_registered_under_the_bar_prefix(): void
    {
        $response = $this->getJson('/api/company/bar/orders');

        $this->assertNotEquals(404, $response->getStatusCode());
    }
}
