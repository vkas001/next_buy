<?php

declare(strict_types=1);

namespace Tests\Feature\Purchase;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

/**
 * S4 — purchase order approval workflow (submit → pending → approved | rejected).
 */
class PurchaseApprovalWorkflowApiTest extends TenantTestCase
{
    use ProvisionsPurchaseCompanyDatabase;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->purchaseCompanyId = 7712;

        $this->bootPurchaseCompany([
            'purchase_order:view',
            'purchase_order:create',
            'purchase_order:submit',
            'purchase_order:approve',
        ]);
    }

    protected function tearDown(): void
    {
        $this->cleanupPurchaseCompany();

        parent::tearDown();
    }

    public function test_a_new_purchase_order_starts_pending_approval(): void
    {
        $this->authCompany()->postJson('/api/company/purchase/purchase-orders', $this->poPayload())
            ->assertCreated()
            ->assertJsonPath('data.approval_status', 'pending')
            ->assertJsonPath('data.can_approve', true);
    }

    public function test_approve_marks_the_order_approved_and_is_idempotent(): void
    {
        $id = $this->createPo();

        $this->authCompany()->postJson("/api/company/purchase/purchase-orders/{$id}/approve", [
            'approval_notes' => 'Within budget',
        ])
            ->assertOk()
            ->assertJsonPath('data.approval_status', 'approved')
            ->assertJsonPath('data.approval_notes', 'Within budget')
            ->assertJsonPath('data.can_approve', false);

        // Idempotent: approving again does not change the decision.
        $this->authCompany()->postJson("/api/company/purchase/purchase-orders/{$id}/approve")
            ->assertOk()
            ->assertJsonPath('data.approval_status', 'approved')
            ->assertJsonPath('data.approval_notes', 'Within budget');
    }

    public function test_reject_marks_the_order_rejected(): void
    {
        $id = $this->createPo();

        $this->authCompany()->postJson("/api/company/purchase/purchase-orders/{$id}/reject", [
            'approval_notes' => 'Wrong supplier rate',
        ])
            ->assertOk()
            ->assertJsonPath('data.approval_status', 'rejected')
            ->assertJsonPath('data.approval_notes', 'Wrong supplier rate');
    }

    private function createPo(): int
    {
        $response = $this->authCompany()->postJson('/api/company/purchase/purchase-orders', $this->poPayload());

        $response->assertCreated();

        return (int) $response->json('data.id');
    }

    /**
     * @return array<string, mixed>
     */
    private function poPayload(): array
    {
        return [
            'supplier_account_id' => $this->purchaseSupplierAccountId,
            'order_date' => now()->toDateString(),
            'items' => [[
                'item_id' => $this->purchaseItemId,
                'item_unit_id' => $this->purchaseItemUnitId,
                'quantity_ordered' => 5,
                'unit_cost' => 100,
            ]],
        ];
    }
}
