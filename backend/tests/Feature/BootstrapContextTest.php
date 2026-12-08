<?php

namespace Tests\Feature;

use App\Models\CentralCompanyDomain;
use App\Models\Tenant;
use App\Services\Tenancy\HostResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BootstrapContextTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Tenant row + tenant-level domain + company-level domain. Events are
        // suppressed so no tenant database is created for this resolution test.
        $this->tenant = Tenant::withoutEvents(function (): Tenant {
            return Tenant::create([
                'id' => 't1',
                'name' => 'Tenant One',
                'is_active' => true,
            ]);
        });

        $this->tenant->domains()->create(['domain' => 'tenant1.ibiz2.test']);

        CentralCompanyDomain::create([
            'tenant_id' => 't1',
            'company_id' => 7,
            'domain' => 'company1.ibiz2.test',
        ]);
    }

    public function test_central_host_resolves_to_central_realm(): void
    {
        $this->getJson('/api/bootstrap/context')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.realm', 'central');
    }

    public function test_unknown_host_resolves_to_unknown_realm(): void
    {
        $this->getJson('/api/bootstrap/context', ['X-Tenant' => 'nobody.ibiz2.test'])
            ->assertOk()
            ->assertJsonPath('data.realm', 'unknown');
    }

    public function test_tenant_domain_resolves_to_tenant_realm(): void
    {
        $this->getJson('/api/bootstrap/context', ['X-Tenant' => 'tenant1.ibiz2.test'])
            ->assertOk()
            ->assertJsonPath('data.realm', 'tenant')
            ->assertJsonPath('data.tenant_id', 't1')
            ->assertJsonPath('data.tenant_name', 'Tenant One');
    }

    public function test_company_domain_resolves_to_company_realm(): void
    {
        $this->getJson('/api/bootstrap/context', ['X-Tenant' => 'company1.ibiz2.test'])
            ->assertOk()
            ->assertJsonPath('data.realm', 'company')
            ->assertJsonPath('data.tenant_id', 't1')
            ->assertJsonPath('data.company_id', 7);
    }

    public function test_host_resolver_prefers_exact_match(): void
    {
        $resolved = app(HostResolver::class)->resolve('tenant1.ibiz2.test');
        $this->assertSame('tenant', $resolved['realm']);
        $this->assertSame('t1', $resolved['tenant']->id);

        $resolved = app(HostResolver::class)->resolve('company1.ibiz2.test');
        $this->assertSame('company', $resolved['realm']);
        $this->assertSame(7, $resolved['company_id']);
    }
}
