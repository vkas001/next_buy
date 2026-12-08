<?php

declare(strict_types=1);

namespace Tests\Feature\Cafe;

use Ibiz\Modules\Masters\Database\Seeders\NumberingTypeSeeder;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * Cafe front-of-house (P1–P4): menu + modifiers (server-recomputed line price),
 * tender / split bills / tips through the core sale pipeline, KDS tickets, and
 * recipe ingredient depletion through the shared stock ledger.
 */
class CafeFrontOfHouseTest extends TenantTestCase
{
    use InteractsWithCafeCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installCafeModule();
        $this->grantCafePermissions();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);

        $this->withinCompany(fn () => (new NumberingTypeSeeder)->run());
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    private function seedCategory(string $code = 'DRINKS'): int
    {
        return (int) $this->authCompany()
            ->postJson('/api/company/cafe/menu/categories', [
                'name' => 'Category '.$code,
                'code' => $code,
            ])
            ->assertCreated()
            ->json('data.id');
    }

    /**
     * @return array{0: int, 1: int} the modifier group id and modifier id
     */
    private function seedModifierGroup(string $code = 'MILK', int $delta = 50): array
    {
        $groupId = (int) $this->authCompany()
            ->postJson('/api/company/cafe/menu/modifier-groups', [
                'name' => 'Group '.$code,
                'code' => $code,
                'selection_type' => 'single',
                'max_select' => 1,
            ])
            ->assertCreated()
            ->json('data.id');

        $modifierId = (int) $this->authCompany()
            ->postJson('/api/company/cafe/menu/modifiers', [
                'modifier_group_id' => $groupId,
                'name' => 'Whole '.$code,
                'price_delta_minor' => $delta,
            ])
            ->assertCreated()
            ->json('data.id');

        return [$groupId, $modifierId];
    }

    private function seedStation(string $code = 'KITCHEN'): int
    {
        return (int) $this->authCompany()
            ->postJson('/api/company/cafe/stations', [
                'name' => 'Station '.$code,
                'code' => $code,
                'type' => 'kitchen',
            ])
            ->assertCreated()
            ->json('data.id');
    }

    private function seedMenuItem(string $code, int $basePriceMinor, ?int $itemId = null, ?int $stationId = null, ?int $categoryId = null): int
    {
        return (int) $this->authCompany()
            ->postJson('/api/company/cafe/menu/items', [
                'category_id' => $categoryId,
                'station_id' => $stationId,
                'item_id' => $itemId,
                'name' => 'Item '.$code,
                'code' => $code,
                'base_price_minor' => $basePriceMinor,
            ])
            ->assertCreated()
            ->json('data.id');
    }

    private function openOrder(string $type = 'takeaway'): int
    {
        return (int) $this->authCompany()
            ->postJson('/api/company/cafe/orders', ['type' => $type])
            ->assertCreated()
            ->json('data.id');
    }

    public function test_menu_catalog_crud_and_modifier_group_attachment(): void
    {
        $categoryId = $this->seedCategory('HOT');
        [$groupId] = $this->seedModifierGroup('SHOTS', 0);
        $itemId = $this->seedMenuItem('ESPRESSO', 250, null, null, $categoryId);

        $this->authCompany()
            ->postJson("/api/company/cafe/menu/items/{$itemId}/modifier-groups", ['modifier_group_ids' => [$groupId]])
            ->assertOk();

        $this->authCompany()
            ->getJson('/api/company/cafe/menu/items/'.$itemId)
            ->assertOk()
            ->assertJsonPath('data.category_id', $categoryId)
            ->assertJsonCount(1, 'data.modifier_groups');

        $this->authCompany()->getJson('/api/company/cafe/menu/categories')
            ->assertOk()
            ->assertJsonFragment(['code' => 'HOT']);
    }

    public function test_menu_line_price_is_recomputed_from_base_plus_modifier_deltas(): void
    {
        [$groupId, $modifierId] = $this->seedModifierGroup('MILK', 50);
        $menuItemId = $this->seedMenuItem('LATTE', 300, null, null, $this->seedCategory('COFFEE'));

        $this->authCompany()
            ->postJson("/api/company/cafe/menu/items/{$menuItemId}/modifier-groups", ['modifier_group_ids' => [$groupId]])
            ->assertOk();

        $orderId = $this->openOrder();

        // The client unit price is ignored for a menu line; the server recomputes.
        $this->authCompany()
            ->postJson("/api/company/cafe/orders/{$orderId}/lines", [
                'menu_item_id' => $menuItemId,
                'modifiers' => [$modifierId],
                'quantity' => 2,
                'unit_price_minor' => 1,
            ])
            ->assertCreated()
            ->assertJsonPath('data.base_price_minor', 300)
            ->assertJsonPath('data.unit_price_minor', 350)
            ->assertJsonPath('data.amount_minor', 700)
            ->assertJsonCount(1, 'data.modifiers');

        $this->authCompany()->getJson('/api/company/cafe/orders/'.$orderId)
            ->assertOk()
            ->assertJsonPath('data.total_minor', 700);
    }

    public function test_a_modifier_not_attached_to_the_item_is_rejected(): void
    {
        $menuItemId = $this->seedMenuItem('MOCHA', 300, null, null, $this->seedCategory('COFFEE'));
        [, $orphanModifierId] = $this->seedModifierGroup('SYRUP', 40);

        $orderId = $this->openOrder();

        $this->authCompany()
            ->postJson("/api/company/cafe/orders/{$orderId}/lines", [
                'menu_item_id' => $menuItemId,
                'modifiers' => [$orphanModifierId],
                'quantity' => 1,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('modifiers');
    }

    public function test_completing_with_split_tenders_and_a_tip_settles_the_sale(): void
    {
        $itemId = $this->seedInventoryItem('LATTE');
        $menuItemId = $this->seedMenuItem('LATTE', 300, $itemId, null, $this->seedCategory('COFFEE'));

        $orderId = $this->openOrder();

        $this->authCompany()
            ->postJson("/api/company/cafe/orders/{$orderId}/lines", [
                'menu_item_id' => $menuItemId,
                'quantity' => 2,
            ])
            ->assertCreated();

        // 2 × 300 = 600 subtotal, +50 tip = 650, settled by two tenders.
        $this->authCompany()
            ->postJson("/api/company/cafe/orders/{$orderId}/complete", [
                'tip_minor' => 50,
                'tenders' => [
                    ['amount' => 400, 'payment_type' => 'cash'],
                    ['amount' => 250, 'payment_type' => 'card'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.tip_minor', 50)
            ->assertJsonPath('data.sale_total_minor', 650);

        $company = DB::connection('company');
        $documentId = (int) $company->table('cafe_orders')->where('id', $orderId)->value('sales_document_id');

        $document = $company->table('sales_documents')->where('id', $documentId)->first();
        $this->assertSame(650, (int) $document->total_amount, 'The tip was not added to the sale total.');
        $this->assertSame(650, (int) $document->amount_paid, 'The sale was not fully settled by the tenders.');

        $payments = $company->table('sales_payments')->where('sales_document_id', $documentId)->get();
        $this->assertCount(2, $payments, 'Split tenders did not create two payments.');
        $this->assertSame(650, $payments->sum('amount'));

        // Each tender posts its own balanced receipt voucher.
        $receipts = $company->table('vouchers')->where('source_type', 'sales_payment')->get();
        $this->assertCount(2, $receipts);
        foreach ($receipts as $receipt) {
            $debit = (int) $company->table('voucher_details')->where('voucher_id', $receipt->id)->where('type', 'D')->sum('amount');
            $credit = (int) $company->table('voucher_details')->where('voucher_id', $receipt->id)->where('type', 'C')->sum('amount');
            $this->assertSame($debit, $credit, 'A tender receipt voucher is not balanced.');
        }
    }

    public function test_tenders_must_sum_to_the_sale_total(): void
    {
        $menuItemId = $this->seedMenuItem('TEA', 300, null, null, $this->seedCategory('TEA'));

        $orderId = $this->openOrder();

        $this->authCompany()
            ->postJson("/api/company/cafe/orders/{$orderId}/lines", [
                'menu_item_id' => $menuItemId,
                'quantity' => 2,
            ])
            ->assertCreated();

        $this->authCompany()
            ->postJson("/api/company/cafe/orders/{$orderId}/complete", [
                'tenders' => [['amount' => 599, 'payment_type' => 'cash']],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('tenders');
    }

    public function test_kds_tears_off_a_ticket_and_advances_it(): void
    {
        $stationId = $this->seedStation('BAR');
        $menuItemId = $this->seedMenuItem('FLAT_WHITE', 320, null, $stationId, $this->seedCategory('COFFEE'));

        $orderId = $this->openOrder();

        $this->authCompany()
            ->postJson("/api/company/cafe/orders/{$orderId}/lines", [
                'menu_item_id' => $menuItemId,
                'quantity' => 1,
            ])
            ->assertCreated();

        $tickets = $this->authCompany()
            ->getJson('/api/company/cafe/kds/tickets?station_id='.$stationId)
            ->assertOk()
            ->json('data');

        $this->assertCount(1, $tickets);
        $this->assertSame('pending', $tickets[0]['status']);
        $this->assertCount(1, $tickets[0]['items']);
        $ticketId = (int) $tickets[0]['id'];

        $this->authCompany()->postJson("/api/company/cafe/kds/tickets/{$ticketId}/status", ['status' => 'in_progress'])
            ->assertOk()->assertJsonPath('data.status', 'in_progress');
        $this->authCompany()->postJson("/api/company/cafe/kds/tickets/{$ticketId}/status", ['status' => 'ready'])
            ->assertOk()->assertJsonPath('data.status', 'ready');
        $this->authCompany()->postJson("/api/company/cafe/kds/tickets/{$ticketId}/status", ['status' => 'served'])
            ->assertOk()->assertJsonPath('data.status', 'served');

        $this->assertNotNull(DB::connection('company')->table('cafe_tickets')->where('id', $ticketId)->value('served_at'));

        // Served tickets drop off the default board.
        $this->authCompany()->getJson('/api/company/cafe/kds/tickets?station_id='.$stationId)
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_completing_an_order_depletes_recipe_ingredients(): void
    {
        $ingredientId = $this->seedInventoryItem('MILK');

        // The menu item is non-inventory (no linked item); its recipe owns stock.
        $menuItemId = $this->seedMenuItem('CAPPUCCINO', 350, null, null, $this->seedCategory('COFFEE'));

        $this->authCompany()
            ->postJson('/api/company/cafe/recipes', [
                'menu_item_id' => $menuItemId,
                'name' => 'Cappuccino mix',
                'lines' => [
                    ['ingredient_item_id' => $ingredientId, 'quantity' => '0.200'],
                ],
            ])
            ->assertCreated()
            ->assertJsonCount(1, 'data.lines');

        $orderId = $this->openOrder();

        $this->authCompany()
            ->postJson("/api/company/cafe/orders/{$orderId}/lines", [
                'menu_item_id' => $menuItemId,
                'quantity' => 3,
            ])
            ->assertCreated();

        $this->authCompany()->postJson("/api/company/cafe/orders/{$orderId}/complete")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');

        $company = DB::connection('company');

        $movement = $company->table('stock_transactions')
            ->where('reference_type', 'cafe_order')
            ->where('reference_id', $orderId)
            ->where('item_id', $ingredientId)
            ->first();

        $this->assertNotNull($movement, 'Recipe ingredient depletion did not post a stock movement.');
        $this->assertEqualsWithDelta(0.6, (float) $movement->quantity_out, 0.0001, 'Ingredient depletion quantity is wrong.');

        $onHand = (float) $company->table('stock_masters')
            ->where('item_id', $ingredientId)
            ->value('current_quantity');
        $this->assertEqualsWithDelta(999.4, $onHand, 0.0001, 'Ingredient stock was not decremented.');
    }
}
