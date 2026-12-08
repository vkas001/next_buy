<?php

declare(strict_types=1);

namespace Tests\Feature\Purchase;

use Tests\TenantTestCase;

/**
 * Purchase type CRUD API (company tier) under
 * api/company/purchase/purchase-types.
 */
class PurchaseTypeApiTest extends TenantTestCase
{
    use InteractsWithPurchaseCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installPurchaseModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_index_returns_paginated_purchase_types(): void
    {
        $this->authCompany()->postJson('/api/company/purchase/purchase-types', [
            'name' => 'Local Goods',
            'code' => 'LOC_GOODS',
            'purchase_nature' => 'local_goods',
        ])->assertCreated();

        $response = $this->authCompany()->getJson('/api/company/purchase/purchase-types');

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
        $this->assertSame('Local Goods', $response->json('data.0.name'));
    }

    public function test_purchase_type_can_be_created(): void
    {
        $response = $this->authCompany()->postJson('/api/company/purchase/purchase-types', [
            'name' => 'Import Purchase',
            'alias' => 'Import',
            'code' => 'IMP_PUR',
            'purchase_nature' => 'import_goods',
            'tax_mode' => 'taxable',
            'inventory_effect' => true,
            'vat_claimable' => true,
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.name', 'Import Purchase');
        $response->assertJsonPath('data.code', 'IMP_PUR');
        // Frontend contract exposes default_account_id alongside the column.
        $this->assertArrayHasKey('default_account_id', $response->json('data'));
    }

    public function test_purchase_type_name_must_be_unique(): void
    {
        $payload = [
            'name' => 'Local Goods',
            'code' => 'LOC_GOODS',
            'purchase_nature' => 'local_goods',
        ];

        $this->authCompany()->postJson('/api/company/purchase/purchase-types', $payload)->assertCreated();

        $this->authCompany()->postJson('/api/company/purchase/purchase-types', [
            'name' => 'Local Goods',
            'code' => 'OTHER_CODE',
            'purchase_nature' => 'local_goods',
        ])->assertStatus(422)->assertJsonValidationErrors('name');

        $this->authCompany()->postJson('/api/company/purchase/purchase-types', [
            'name' => 'Another Name',
            'code' => 'LOC_GOODS',
            'purchase_nature' => 'local_goods',
        ])->assertStatus(422)->assertJsonValidationErrors('code');
    }

    public function test_purchase_type_can_be_updated(): void
    {
        $id = $this->authCompany()->postJson('/api/company/purchase/purchase-types', [
            'name' => 'Local Goods',
            'code' => 'LOC_GOODS',
            'purchase_nature' => 'local_goods',
        ])->json('data.id');

        $response = $this->authCompany()->putJson('/api/company/purchase/purchase-types/'.$id, [
            'name' => 'Local Goods Updated',
            'is_active' => false,
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.name', 'Local Goods Updated');
        $response->assertJsonPath('data.is_active', false);
    }

    public function test_purchase_type_can_be_shown_and_deleted(): void
    {
        $id = $this->authCompany()->postJson('/api/company/purchase/purchase-types', [
            'name' => 'Disposable',
            'code' => 'DISP',
            'purchase_nature' => 'local_goods',
        ])->json('data.id');

        $this->authCompany()->getJson('/api/company/purchase/purchase-types/'.$id)
            ->assertOk()
            ->assertJsonPath('data.id', $id);

        $this->authCompany()->deleteJson('/api/company/purchase/purchase-types/'.$id)
            ->assertNoContent();

        $this->authCompany()->getJson('/api/company/purchase/purchase-types/'.$id)
            ->assertNotFound();
    }
}
