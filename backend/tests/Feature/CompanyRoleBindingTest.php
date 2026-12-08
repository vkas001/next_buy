<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyAssignment;
use Tests\TenantTestCase;

/**
 * Audit H1/M4 regression coverage: entering a company must bind the
 * assignment's role for the request only — never rewrite the user's
 * persisted Spatie roles — and inactive companies are not enterable.
 */
class CompanyRoleBindingTest extends TenantTestCase
{
    public function test_activate_binds_role_without_persisting_it(): void
    {
        $this->withinTenant(function () {
            $this->managementUser->companyAssignments()->create([
                'company_id' => $this->company->id,
                'role_id' => $this->managerRole->id,
            ]);
        });

        $this->actingAsManagementUser()
            ->postJson("/api/tenant/companies/{$this->company->id}/activate")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Test Company')
            ->assertJsonPath('data.role', 'Manager')
            ->assertJsonPath('data.role_id', $this->managerRole->id);

        // The persisted RBAC state must be untouched: no roles were written.
        $this->withinTenant(function () {
            $this->assertSame(0, $this->managementUser->fresh()->roles()->count());
        });
    }

    public function test_activate_does_not_overwrite_existing_persisted_roles(): void
    {
        $this->withinTenant(function () {
            $this->managementUser->syncRoles([$this->accountantRole]);
            $this->managementUser->companyAssignments()->create([
                'company_id' => $this->company->id,
                'role_id' => $this->managerRole->id,
            ]);
        });

        $this->actingAsManagementUser()
            ->postJson("/api/tenant/companies/{$this->company->id}/activate")
            ->assertOk()
            ->assertJsonPath('data.role', 'Manager');

        $this->withinTenant(function () {
            $fresh = $this->managementUser->fresh();
            $fresh->load('roles');

            $this->assertSame([$this->accountantRole->id], $fresh->roles->pluck('id')->all());
        });
    }

    public function test_company_scoped_request_does_not_mutate_persisted_roles(): void
    {
        $this->withinTenant(function () {
            $this->managementUser->companyAssignments()->create([
                'company_id' => $this->company->id,
                'role_id' => $this->accountantRole->id,
            ]);
        });

        $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->company->id)
            ->getJson('/api/tenant/auth/me')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->withinTenant(function () {
            $this->assertSame(0, $this->managementUser->fresh()->roles()->count());
        });
    }

    public function test_activate_rejects_inactive_company(): void
    {
        $inactiveCompanyId = 0;

        $this->withinTenant(function () use (&$inactiveCompanyId) {
            $inactive = Company::create([
                'name' => 'Inactive Co',
                'date_type' => 'AD',
                'is_active' => false,
            ]);

            $this->managementUser->companyAssignments()->create([
                'company_id' => $inactive->id,
                'role_id' => $this->managerRole->id,
            ]);

            $inactiveCompanyId = $inactive->id;
        });

        $this->actingAsManagementUser()
            ->postJson("/api/tenant/companies/{$inactiveCompanyId}/activate")
            ->assertStatus(403)
            ->assertJsonPath('error', 'company_inactive');
    }

    public function test_activate_rejects_unassigned_company(): void
    {
        $otherCompanyId = 0;

        $this->withinTenant(function () use (&$otherCompanyId) {
            $other = Company::create(['name' => 'Other Co', 'date_type' => 'AD']);
            $otherCompanyId = $other->id;
        });

        $this->actingAsManagementUser()
            ->postJson("/api/tenant/companies/{$otherCompanyId}/activate")
            ->assertStatus(403)
            ->assertJsonPath('error', 'company_access_denied');
    }

    public function test_revoked_assignment_blocks_subsequent_access(): void
    {
        $this->withinTenant(function () {
            CompanyAssignment::query()
                ->where('user_id', $this->managementUser->id)
                ->delete();
        });

        $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->company->id)
            ->getJson('/api/tenant/auth/me')
            ->assertStatus(403)
            ->assertJsonPath('error', 'Company access denied.');
    }
}
