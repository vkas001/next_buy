<?php

namespace Tests\Feature;

use App\Models\CompanyAssignment;
use App\Models\User;
use Tests\TenantTestCase;

class CentralManagesAssignmentsTest extends TenantTestCase
{
    protected string $centralToken;

    protected function setUp(): void
    {
        parent::setUp();

        // The acting principal is a central administrator: central users
        // table has no username column, and the token carries no tenant claim.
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

    public function test_central_admin_grants_company_assignment(): void
    {
        $response = $this->withToken($this->centralToken)
            ->postJson("/api/central/tenants/{$this->tenant->id}/users/{$this->managementUser->id}/assignments", [
                'company_id' => $this->company->id,
                'role_id' => $this->managerRole->id,
            ]);

        if ($response->status() !== 201) {
            dump('STATUS '.$response->status().' BODY: '.substr((string) $response->content(), 0, 500));
        }

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Company assignment saved')
            ->assertJsonPath('data.company_id', $this->company->id)
            ->assertJsonPath('data.company_name', 'Test Company')
            ->assertJsonPath('data.role_id', $this->managerRole->id)
            ->assertJsonPath('data.role', 'Manager');

        $row = $this->withinTenant(fn () => CompanyAssignment::query()
            ->where('user_id', $this->managementUser->id)
            ->where('company_id', $this->company->id)
            ->first());

        $this->assertNotNull($row, 'pivot row must exist in the tenant database');
        $this->assertSame($this->managerRole->id, $row->role_id);
    }

    public function test_granting_the_same_company_again_updates_the_role(): void
    {
        $endpoint = "/api/central/tenants/{$this->tenant->id}/users/{$this->managementUser->id}/assignments";

        $this->withToken($this->centralToken)->postJson($endpoint, [
            'company_id' => $this->company->id,
            'role_id' => $this->managerRole->id,
        ])->assertStatus(201);

        $this->withToken($this->centralToken)->postJson($endpoint, [
            'company_id' => $this->company->id,
            'role_id' => $this->accountantRole->id,
        ])->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.role_id', $this->accountantRole->id);

        $rows = $this->withinTenant(fn () => CompanyAssignment::query()
            ->where('user_id', $this->managementUser->id)
            ->get());

        $this->assertCount(1, $rows, 'duplicate grant must update, not duplicate');
        $this->assertSame($this->accountantRole->id, $rows->first()->role_id);
    }

    public function test_central_admin_updates_assignment_role(): void
    {
        $this->withToken($this->centralToken)->postJson(
            "/api/central/tenants/{$this->tenant->id}/users/{$this->managementUser->id}/assignments",
            ['company_id' => $this->company->id, 'role_id' => $this->managerRole->id]
        )->assertStatus(201);

        $response = $this->withToken($this->centralToken)->putJson(
            "/api/central/tenants/{$this->tenant->id}/users/{$this->managementUser->id}/assignments/{$this->company->id}",
            ['role_id' => $this->accountantRole->id]
        );

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Company assignment updated')
            ->assertJsonPath('data.company_id', $this->company->id)
            ->assertJsonPath('data.company_name', 'Test Company')
            ->assertJsonPath('data.role_id', $this->accountantRole->id)
            ->assertJsonPath('data.role', 'Accountant');

        $row = $this->withinTenant(fn () => CompanyAssignment::query()
            ->where('user_id', $this->managementUser->id)
            ->where('company_id', $this->company->id)
            ->first());
        $this->assertSame($this->accountantRole->id, $row->role_id);
    }

    public function test_update_unknown_assignment_returns_404(): void
    {
        $this->withToken($this->centralToken)->putJson(
            "/api/central/tenants/{$this->tenant->id}/users/{$this->managementUser->id}/assignments/{$this->company->id}",
            ['role_id' => $this->managerRole->id]
        )->assertStatus(404)
            ->assertJsonPath('success', false);
    }

    public function test_central_admin_revokes_assignment(): void
    {
        $this->withToken($this->centralToken)->postJson(
            "/api/central/tenants/{$this->tenant->id}/users/{$this->managementUser->id}/assignments",
            ['company_id' => $this->company->id, 'role_id' => $this->managerRole->id]
        )->assertStatus(201);

        $this->withToken($this->centralToken)
            ->deleteJson("/api/central/tenants/{$this->tenant->id}/users/{$this->managementUser->id}/assignments/{$this->company->id}")
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Company assignment revoked');

        $exists = $this->withinTenant(fn () => CompanyAssignment::query()
            ->where('user_id', $this->managementUser->id)
            ->where('company_id', $this->company->id)
            ->exists());
        $this->assertFalse($exists, 'pivot row must be gone after revoke');
    }

    public function test_revoke_unknown_assignment_returns_404(): void
    {
        $this->withToken($this->centralToken)
            ->deleteJson("/api/central/tenants/{$this->tenant->id}/users/{$this->managementUser->id}/assignments/{$this->company->id}")
            ->assertStatus(404)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'The user is not assigned to this company.');
    }

    public function test_invalid_company_id_returns_422(): void
    {
        $this->withToken($this->centralToken)->postJson(
            "/api/central/tenants/{$this->tenant->id}/users/{$this->managementUser->id}/assignments",
            ['company_id' => 999999, 'role_id' => $this->managerRole->id]
        )->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_management_users_list_includes_assignments_nested(): void
    {
        $this->withToken($this->centralToken)->postJson(
            "/api/central/tenants/{$this->tenant->id}/users/{$this->managementUser->id}/assignments",
            ['company_id' => $this->company->id, 'role_id' => $this->managerRole->id]
        )->assertStatus(201);

        $response = $this->withToken($this->centralToken)
            ->getJson("/api/central/tenants/{$this->tenant->id}/management-users");

        $response->assertStatus(200)
            ->assertJsonPath('success', true);

        $user = collect($response->json('data'))
            ->first(fn (array $u) => $u['id'] === $this->managementUser->id);

        $this->assertNotNull($user);
        $this->assertSame('Mgmt Admin', $user['name']);
        $this->assertTrue($user['is_active']);
        $this->assertArrayHasKey('can_manage_all_companies', $user);

        $assignment = collect($user['assignments'])
            ->first(fn (array $a) => $a['company_id'] === $this->company->id);

        $this->assertNotNull($assignment, 'assignment must be nested in the list');
        $this->assertSame('Test Company', $assignment['company_name']);
        $this->assertSame($this->managerRole->id, $assignment['role_id']);
        $this->assertSame('Manager', $assignment['role']);
    }

    public function test_options_lists_tenant_roles_and_active_companies(): void
    {
        $response = $this->withToken($this->centralToken)
            ->getJson("/api/central/tenants/{$this->tenant->id}/management-options");

        $response->assertStatus(200)->assertJsonPath('success', true);

        $roles = collect($response->json('data.roles'));
        $companies = collect($response->json('data.companies'));

        $this->assertTrue($roles->contains(fn ($r) => $r['id'] === $this->managerRole->id));
        $this->assertTrue($companies->contains(fn ($c) => $c['id'] === $this->company->id && $c['name'] === 'Test Company'));
    }
}
