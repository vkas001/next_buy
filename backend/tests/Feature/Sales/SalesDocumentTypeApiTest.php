<?php

declare(strict_types=1);

namespace Tests\Feature\Sales;

use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\TenantTestCase;

/**
 * Sales document type CRUD API (company tier) under
 * api/company/sales/sales-document-types.
 */
class SalesDocumentTypeApiTest extends TenantTestCase
{
    use InteractsWithSalesCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installSalesModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_index_returns_paginated_types(): void
    {
        $this->authCompany()->postJson('/api/company/sales/sales-document-types', [
            'name' => 'Tax Invoice',
            'code' => 'tax_invoice',
            'alias' => 'INV',
        ])->assertCreated();

        $response = $this->authCompany()->getJson('/api/company/sales/sales-document-types');

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
        $this->assertSame('Tax Invoice', $response->json('data.0.name'));
    }

    public function test_type_can_be_created_updated_shown_and_deleted(): void
    {
        $id = $this->authCompany()->postJson('/api/company/sales/sales-document-types', [
            'name' => 'Quotation',
            'code' => 'quotation',
            'alias' => 'QT',
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Quotation')
            ->assertJsonPath('data.is_system', false)
            ->json('data.id');

        $this->authCompany()->getJson('/api/company/sales/sales-document-types/'.$id)
            ->assertOk()
            ->assertJsonPath('data.id', $id);

        $this->authCompany()->putJson('/api/company/sales/sales-document-types/'.$id, [
            'name' => 'Quotation Updated',
            'is_active' => false,
        ])->assertOk()
            ->assertJsonPath('data.name', 'Quotation Updated')
            ->assertJsonPath('data.is_active', false);

        $this->authCompany()->deleteJson('/api/company/sales/sales-document-types/'.$id)
            ->assertNoContent();

        $this->authCompany()->getJson('/api/company/sales/sales-document-types/'.$id)
            ->assertNotFound();
    }

    public function test_type_name_and_code_must_be_unique(): void
    {
        $this->authCompany()->postJson('/api/company/sales/sales-document-types', [
            'name' => 'Tax Invoice',
            'code' => 'tax_invoice',
        ])->assertCreated();

        $this->authCompany()->postJson('/api/company/sales/sales-document-types', [
            'name' => 'Tax Invoice',
            'code' => 'other_code',
        ])->assertStatus(422)->assertJsonValidationErrors('name');

        $this->authCompany()->postJson('/api/company/sales/sales-document-types', [
            'name' => 'Other Name',
            'code' => 'tax_invoice',
        ])->assertStatus(422)->assertJsonValidationErrors('code');
    }

    public function test_system_type_cannot_be_deleted(): void
    {
        $id = DB::connection('company')->table('sales_document_types')->insertGetId([
            'name' => 'System Invoice',
            'code' => 'system_invoice',
            'is_default' => true,
            'is_system' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->authCompany()->deleteJson('/api/company/sales/sales-document-types/'.$id)
            ->assertStatus(422)
            ->assertJsonValidationErrors('id');
    }

    public function test_index_requires_view_permission(): void
    {
        $this->withinTenant(function (): void {
            $this->managementUser->revokePermissionTo('sales_document_type:view');
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->authCompany()->getJson('/api/company/sales/sales-document-types')
            ->assertForbidden();
    }

    public function test_writes_require_create_permission(): void
    {
        $this->withinTenant(function (): void {
            $this->managementUser->revokePermissionTo('sales_document_type:create');
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->authCompany()->postJson('/api/company/sales/sales-document-types', [
            'name' => 'Blocked',
            'code' => 'blocked',
        ])->assertForbidden();
    }
}
