<?php

namespace Tests\Feature;

use App\Models\CentralCompanyDomain;
use App\Models\User;
use Tests\TenantTestCase;

class CentralCompanyDomainTest extends TenantTestCase
{
    protected string $centralToken;

    protected function setUp(): void
    {
        parent::setUp();

        // Central administrator principal (token carries no tenant claim).
        $centralAdmin = User::create([
            'name' => 'Central Admin',
            'email' => 'central-admin@example.com',
            'password' => bcrypt('secret123'),
            'is_active' => true,
        ]);
        $token = $centralAdmin->createToken('auth_token');
        $token->token->forceFill(['tenant_id' => null])->save();
        $this->centralToken = $token->accessToken;
    }

    public function test_central_admin_binds_lists_and_unbinds_company_domain(): void
    {
        $endpoint = "/api/central/tenants/{$this->tenant->id}/companies/{$this->company->id}/domains";

        $created = $this->withToken($this->centralToken)
            ->postJson($endpoint, ['domain' => 'acme.example.com'])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->json('data');

        $this->withToken($this->centralToken)
            ->getJson($endpoint)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.domain', 'acme.example.com');

        $this->withToken($this->centralToken)
            ->deleteJson($endpoint.'/'.$created['id'])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->withToken($this->centralToken)
            ->getJson($endpoint)
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_central_admin_updates_company_domain(): void
    {
        $endpoint = "/api/central/tenants/{$this->tenant->id}/companies/{$this->company->id}/domains";

        $created = $this->withToken($this->centralToken)
            ->postJson($endpoint, ['domain' => 'old.example.com'])
            ->assertCreated()
            ->json('data');

        $this->withToken($this->centralToken)
            ->putJson($endpoint.'/'.$created['id'], ['domain' => 'new.example.com'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.domain', 'new.example.com');

        $this->assertTrue(
            CentralCompanyDomain::query()->where('domain', 'new.example.com')->exists()
        );
        $this->assertFalse(
            CentralCompanyDomain::query()->where('domain', 'old.example.com')->exists()
        );
    }

    public function test_updating_to_a_taken_domain_is_rejected(): void
    {
        $endpoint = "/api/central/tenants/{$this->tenant->id}/companies/{$this->company->id}/domains";

        $first = $this->withToken($this->centralToken)
            ->postJson($endpoint, ['domain' => 'first.example.com'])
            ->assertCreated()
            ->json('data');

        $second = $this->withToken($this->centralToken)
            ->postJson($endpoint, ['domain' => 'second.example.com'])
            ->assertCreated()
            ->json('data');

        $this->withToken($this->centralToken)
            ->putJson($endpoint.'/'.$second['id'], ['domain' => 'first.example.com'])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_updating_unknown_company_domain_returns_404(): void
    {
        $endpoint = "/api/central/tenants/{$this->tenant->id}/companies/{$this->company->id}/domains";

        $this->withToken($this->centralToken)
            ->putJson($endpoint.'/999999', ['domain' => 'any.example.com'])
            ->assertNotFound()
            ->assertJsonPath('success', false);
    }
}
