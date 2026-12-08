<?php

namespace Tests\Feature;

use App\Models\CentralCompanyDomain;
use Tests\TenantTestCase;

class CompanyDetailTest extends TenantTestCase
{
    public function test_summary_returns_unprovisioned_database_state(): void
    {
        $this->actingAsManagementUser()
            ->getJson('/api/tenant/companies/'.$this->company->id.'/summary')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.company_id', $this->company->id)
            ->assertJsonPath('data.name', 'Test Company')
            ->assertJsonPath('data.database.exists', false)
            ->assertJsonPath('data.branches_count', 0)
            ->assertJsonPath('data.voucher_types_count', 0)
            ->assertJsonPath('data.sale_types_count', 0);
    }

    public function test_company_domains_roundtrip(): void
    {
        $created = $this->actingAsManagementUser()
            ->postJson('/api/tenant/companies/'.$this->company->id.'/domains', [
                'domain' => 'acme.example.com',
            ])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->json('data');

        $this->assertSame('acme.example.com', $created['domain']);

        $this->actingAsManagementUser()
            ->getJson('/api/tenant/companies/'.$this->company->id.'/domains')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.domain', 'acme.example.com');

        // Central table is the source of truth.
        $this->withinTenant(function () {
            $this->assertTrue(
                CentralCompanyDomain::query()
                    ->where('domain', 'acme.example.com')
                    ->exists()
            );
        });

        $this->actingAsManagementUser()
            ->deleteJson('/api/tenant/companies/'.$this->company->id.'/domains/'.$created['id'])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->actingAsManagementUser()
            ->getJson('/api/tenant/companies/'.$this->company->id.'/domains')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_company_domain_rejects_duplicate(): void
    {
        $this->actingAsManagementUser()
            ->postJson('/api/tenant/companies/'.$this->company->id.'/domains', [
                'domain' => 'dupe.example.com',
            ])
            ->assertCreated();

        $this->actingAsManagementUser()
            ->postJson('/api/tenant/companies/'.$this->company->id.'/domains', [
                'domain' => 'dupe.example.com',
            ])
            ->assertStatus(422);
    }

    public function test_removing_unknown_company_domain_returns_404(): void
    {
        $this->actingAsManagementUser()
            ->deleteJson('/api/tenant/companies/'.$this->company->id.'/domains/999999')
            ->assertNotFound()
            ->assertJsonPath('success', false);
    }
}
