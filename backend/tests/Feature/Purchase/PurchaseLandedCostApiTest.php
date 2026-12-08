<?php

declare(strict_types=1);

namespace Tests\Feature\Purchase;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * S4 — landed cost: allocated over GRN accepted lines, folded into the item
 * unit cost through the stock movement, vouchers posted and reversed with the
 * GRN lifecycle.
 */
class PurchaseLandedCostApiTest extends TenantTestCase
{
    use ProvisionsPurchaseCompanyDatabase;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->purchaseCompanyId = 7711;

        $this->bootPurchaseCompany([
            'good_receipt_note:view',
            'good_receipt_note:create',
            'good_receipt_note:confirm',
            'good_receipt_note:cancel',
        ]);
    }

    protected function tearDown(): void
    {
        $this->cleanupPurchaseCompany();

        parent::tearDown();
    }

    public function test_landed_cost_is_allocated_and_folded_into_unit_cost(): void
    {
        $grnId = $this->createGrn([
            'landed_costs' => [
                ['name' => 'Freight', 'amount' => 500, 'allocation_basis' => 'value'],
            ],
        ]);

        $this->authCompany()
            ->postJson("/api/company/purchase/good-receipt-notes/{$grnId}/confirm")
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.landed_costs.0.status', 'posted')
            ->assertJsonPath('data.landed_costs.0.amount', 500);

        // unit_cost 100 + 500 / 10 accepted = 150 folded into the valuation.
        $this->assertSame(150, $this->averageCost());
        $this->assertSame(500, $this->landedCostAmount($grnId));

        $voucherId = $this->landedCostVoucherId();
        $this->assertNotNull($voucherId);

        [$debit, $credit] = $this->voucherSums($voucherId);
        $this->assertSame(500, $debit);
        $this->assertSame(500, $credit);
    }

    public function test_landed_cost_splits_across_lines_by_value(): void
    {
        $grnId = $this->createGrn(
            [
                'landed_costs' => [
                    ['name' => 'Duty', 'amount' => 300, 'allocation_basis' => 'value'],
                ],
            ],
            [
                ['quantity_accepted' => 10, 'unit_cost' => 100], // line value 1000
                ['quantity_accepted' => 5, 'unit_cost' => 200],  // line value 1000
            ]
        );

        $this->authCompany()
            ->postJson("/api/company/purchase/good-receipt-notes/{$grnId}/confirm")
            ->assertOk();

        $allocations = DB::connection('company')->table('purchase_landed_cost_allocations')
            ->orderBy('id')->pluck('allocated_amount')->map(fn ($v): int => (int) $v)->all();

        // 300 split evenly because both lines have equal value (1000 each).
        $this->assertSame([150, 150], $allocations);
    }

    public function test_landed_cost_is_reversed_when_a_confirmed_grn_is_cancelled(): void
    {
        $grnId = $this->createGrn([
            'landed_costs' => [['name' => 'Freight', 'amount' => 500]],
        ]);

        $this->authCompany()->postJson("/api/company/purchase/good-receipt-notes/{$grnId}/confirm")->assertOk();
        $this->authCompany()->postJson("/api/company/purchase/good-receipt-notes/{$grnId}/cancel")->assertOk();

        $status = DB::connection('company')->table('purchase_landed_costs')
            ->where('good_receipt_note_id', $grnId)->value('status');

        $this->assertSame('cancelled', $status);
        $this->assertSame(
            1,
            DB::connection('company')->table('vouchers')->where('source_type', 'purchase_landed_cost_reversal')->count()
        );
    }

    public function test_grn_without_landed_costs_posts_one_stock_in_and_no_voucher(): void
    {
        $grnId = $this->createGrn();

        $this->authCompany()->postJson("/api/company/purchase/good-receipt-notes/{$grnId}/confirm")->assertOk();

        $this->assertSame(1, DB::connection('company')->table('stock_transactions')->count());
        $this->assertSame(0, DB::connection('company')->table('vouchers')->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @param  array<int, array<string, mixed>>|null  $lineOverrides
     */
    private function createGrn(array $overrides = [], ?array $lineOverrides = null): int
    {
        $lines = $lineOverrides ?? [['quantity_accepted' => 10, 'unit_cost' => 100]];

        $items = array_map(fn (array $line): array => array_merge([
            'item_id' => $this->purchaseItemId,
            'item_unit_id' => $this->purchaseItemUnitId,
            'quantity_received' => $line['quantity_accepted'],
            'quantity_accepted' => $line['quantity_accepted'],
            'unit_cost' => $line['unit_cost'],
        ], array_diff_key($line, ['quantity_accepted' => true, 'unit_cost' => true])), $lines);

        $payload = array_merge([
            'supplier_account_id' => $this->purchaseSupplierAccountId,
            'receipt_date' => now()->toDateString(),
            'items' => $items,
        ], $overrides);

        $response = $this->authCompany()->postJson('/api/company/purchase/good-receipt-notes', $payload);

        $response->assertCreated();

        return (int) $response->json('data.id');
    }

    private function averageCost(): int
    {
        return (int) DB::connection('company')->table('stock_masters')
            ->where('item_id', $this->purchaseItemId)->value('average_cost');
    }

    private function landedCostAmount(int $grnId): int
    {
        return (int) DB::connection('company')->table('good_receipt_items')
            ->where('good_receipt_note_id', $grnId)->value('landed_cost_amount');
    }

    private function landedCostVoucherId(): ?int
    {
        $id = DB::connection('company')->table('vouchers')
            ->where('source_type', 'purchase_landed_cost')->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function voucherSums(int $voucherId): array
    {
        $rows = DB::connection('company')->table('voucher_details')->where('voucher_id', $voucherId)->get();

        return [
            (int) $rows->where('type', 'D')->sum('amount'),
            (int) $rows->where('type', 'C')->sum('amount'),
        ];
    }
}
