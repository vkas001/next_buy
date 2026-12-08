<?php

namespace Tests\Feature;

use App\Services\Tenancy\CompanyContextResolver;
use RuntimeException;
use Tests\TenantTestCase;

/**
 * Audit M3/L3 regression coverage: a failing company-database activation
 * must never leave poisoned tenant.company_id config behind, and a branch
 * scope without an active company context must fail as a clean 422 instead
 * of querying the wrong connection.
 */
class TenantBusinessContextTest extends TenantTestCase
{
    public function test_branch_scope_without_company_context_is_rejected(): void
    {
        $this->actingAsManagementUser()
            ->withHeader('X-Branch-ID', '7')
            ->getJson('/api/tenant/auth/me')
            ->assertStatus(422)
            ->assertJsonPath('error', 'Invalid branch scope.');
    }

    public function test_failed_company_activation_clears_context_and_returns_422(): void
    {
        // Owner bypass so the request reaches the resolver (assignment
        // verification happens before activation).
        $this->withinTenant(function () {
            $this->managementUser->forceFill(['can_manage_all_companies' => true])->save();
        });

        $resolver = $this->mock(CompanyContextResolver::class);
        $resolver->shouldReceive('resolve')
            ->once()
            ->andThrow(new RuntimeException('company database unavailable'));
        // The catch block must roll back partially-applied context.
        $resolver->shouldReceive('clear')->once();

        $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->company->id)
            ->getJson('/api/tenant/auth/me')
            ->assertStatus(422)
            ->assertJsonPath('error', 'company_context_unavailable');

        $this->assertNull(config('tenant.company_id'));
    }
}
