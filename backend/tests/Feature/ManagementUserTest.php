<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TenantTestCase;

class ManagementUserTest extends TenantTestCase
{
    public function test_index_lists_management_users(): void
    {
        $this->withinTenant(fn () => User::factory()->create([
            'name' => 'Second User',
            'username' => 'seconduser',
            'email' => 'second@example.com',
        ]));

        $this->actingAsManagementUser()
            ->getJson('/api/tenant/users')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Mgmt Admin');
    }

    public function test_index_searches_by_username(): void
    {
        $this->actingAsManagementUser()
            ->getJson('/api/tenant/users?search=mgmtadmin')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.username', 'mgmtadmin');
    }

    public function test_store_creates_management_user_with_inline_assignment(): void
    {
        $this->actingAsManagementUser()
            ->postJson('/api/tenant/users', [
                'name' => 'New Manager',
                'username' => 'newmanager',
                'email' => 'newmanager@example.com',
                'password' => 'secret123',
                'is_active' => true,
                'can_manage_all_companies' => false,
                'assignments' => [
                    ['company_id' => $this->company->id, 'role_id' => $this->managerRole->id],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('success', true);

        [$created, $assignments] = $this->withinTenant(function () {
            $user = User::query()->where('username', 'newmanager')->firstOrFail();

            return [$user, $user->companyAssignments()->get()];
        });

        $this->assertTrue(Hash::check('secret123', $created->password));
        $this->assertFalse($created->can_manage_all_companies);
        $this->assertCount(1, $assignments);
        $this->assertSame($this->company->id, $assignments[0]->company_id);
        $this->assertSame($this->managerRole->id, $assignments[0]->role_id);
    }

    public function test_store_validates_required_fields(): void
    {
        $this->actingAsManagementUser()
            ->postJson('/api/tenant/users', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'username', 'password']);
    }

    public function test_store_rejects_assignment_with_unknown_company(): void
    {
        $this->actingAsManagementUser()
            ->postJson('/api/tenant/users', [
                'name' => 'Bad Assignment',
                'username' => 'badassign',
                'password' => 'secret123',
                'assignments' => [
                    ['company_id' => 99999, 'role_id' => $this->managerRole->id],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['assignments.0.company_id']);

        $exists = $this->withinTenant(
            fn () => User::query()->where('username', 'badassign')->exists()
        );
        $this->assertFalse($exists);
    }

    public function test_show_returns_user_with_assignments(): void
    {
        $this->withinTenant(function () {
            $this->managementUser->companyAssignments()->create([
                'company_id' => $this->company->id,
                'role_id' => $this->managerRole->id,
            ]);
        });

        $this->actingAsManagementUser()
            ->getJson("/api/tenant/users/{$this->managementUser->id}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.username', 'mgmtadmin')
            ->assertJsonPath('data.assignments.0.company_id', $this->company->id)
            ->assertJsonPath('data.assignments.0.role', 'Manager');
    }

    public function test_update_changes_fields_and_hashes_password(): void
    {
        $this->actingAsManagementUser()
            ->putJson("/api/tenant/users/{$this->managementUser->id}", [
                'name' => 'Renamed Admin',
                'password' => 'brand-new-pass',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $fresh = $this->withinTenant(
            fn () => User::query()->findOrFail($this->managementUser->id)
        );

        $this->assertSame('Renamed Admin', $fresh->name);
        $this->assertTrue(Hash::check('brand-new-pass', $fresh->password));
    }

    public function test_destroy_deactivates_instead_of_deleting(): void
    {
        $other = $this->withinTenant(fn () => User::factory()->create([
            'name' => 'Deactivatable User',
            'username' => 'deactivatable',
            'email' => 'deactivatable@example.com',
        ]));

        $this->actingAsManagementUser()
            ->deleteJson("/api/tenant/users/{$other->id}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $stillThere = $this->withinTenant(function () use ($other) {
            $user = User::query()->find($other->id);

            return $user !== null && $user->is_active === false;
        });

        $this->assertTrue($stillThere);
    }

    public function test_cannot_deactivate_self(): void
    {
        $this->actingAsManagementUser()
            ->deleteJson("/api/tenant/users/{$this->managementUser->id}")
            ->assertStatus(409)
            ->assertJsonPath('success', false);
    }

    public function test_cannot_deactivate_last_user_who_can_manage_users(): void
    {
        // An actor that may delete users but is NOT itself a user-manager, so
        // the only remaining user-manager is the target.
        [, $token] = $this->withinTenant(function () {
            $deleter = User::factory()->create([
                'name' => 'Deleter',
                'username' => 'deleter',
                'email' => 'deleter@example.com',
                'is_active' => true,
            ]);
            $deleter->givePermissionTo(
                Permission::firstOrCreate(['name' => 'users:delete', 'guard_name' => 'api'])
            );
            $issued = $deleter->createToken('auth_token');
            $issued->token->forceFill(['tenant_id' => $this->tenant->id])->save();

            return [$deleter, $issued->accessToken];
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->withHeader('X-Tenant-ID', $this->tenant->id)
            ->withToken($token)
            ->deleteJson("/api/tenant/users/{$this->managementUser->id}")
            ->assertStatus(409)
            ->assertJsonPath('success', false);
    }

    public function test_non_owner_cannot_grant_all_companies(): void
    {
        $this->actingAsManagementUser()
            ->postJson('/api/tenant/users', [
                'name' => 'Escalator',
                'username' => 'escalator',
                'password' => 'secret123',
                'can_manage_all_companies' => true,
            ])
            ->assertStatus(403)
            ->assertJsonPath('success', false);
    }

    public function test_owner_can_grant_all_companies(): void
    {
        $this->withinTenant(
            fn () => $this->managementUser->forceFill(['can_manage_all_companies' => true])->save()
        );

        $this->actingAsManagementUser()
            ->postJson('/api/tenant/users', [
                'name' => 'Second Owner',
                'username' => 'secondowner',
                'password' => 'secret123',
                'can_manage_all_companies' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.can_manage_all_companies', true);
    }

    public function test_assign_company_creates_assignment(): void
    {
        $this->actingAsManagementUser()
            ->postJson("/api/tenant/users/{$this->managementUser->id}/assignments", [
                'company_id' => $this->company->id,
                'role_id' => $this->managerRole->id,
            ])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.company_id', $this->company->id)
            ->assertJsonPath('data.role', 'Manager');

        $count = $this->withinTenant(
            fn () => $this->managementUser->companyAssignments()->count()
        );
        $this->assertSame(1, $count);
    }

    public function test_assign_company_updates_existing_assignment_role(): void
    {
        $this->withinTenant(function () {
            $this->managementUser->companyAssignments()->create([
                'company_id' => $this->company->id,
                'role_id' => $this->managerRole->id,
            ]);
        });

        $this->actingAsManagementUser()
            ->postJson("/api/tenant/users/{$this->managementUser->id}/assignments", [
                'company_id' => $this->company->id,
                'role_id' => $this->accountantRole->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.role', 'Accountant');

        $count = $this->withinTenant(
            fn () => $this->managementUser->companyAssignments()->count()
        );
        $this->assertSame(1, $count);
    }

    public function test_assign_company_validates_payload(): void
    {
        $this->actingAsManagementUser()
            ->postJson("/api/tenant/users/{$this->managementUser->id}/assignments", [
                'company_id' => 424242,
                'role_id' => $this->managerRole->id,
            ])
            ->assertStatus(422);
    }

    public function test_update_assignment_changes_role(): void
    {
        $this->withinTenant(function () {
            $this->managementUser->companyAssignments()->create([
                'company_id' => $this->company->id,
                'role_id' => $this->managerRole->id,
            ]);
        });

        $this->actingAsManagementUser()
            ->putJson("/api/tenant/users/{$this->managementUser->id}/assignments/{$this->company->id}", [
                'role_id' => $this->accountantRole->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.role', 'Accountant');
    }

    public function test_update_assignment_returns_404_when_unassigned(): void
    {
        $this->actingAsManagementUser()
            ->putJson("/api/tenant/users/{$this->managementUser->id}/assignments/{$this->company->id}", [
                'role_id' => $this->accountantRole->id,
            ])
            ->assertStatus(404)
            ->assertJsonPath('success', false);
    }

    public function test_revoke_assignment_removes_it(): void
    {
        $this->withinTenant(function () {
            $this->managementUser->companyAssignments()->create([
                'company_id' => $this->company->id,
                'role_id' => $this->managerRole->id,
            ]);
        });

        $this->actingAsManagementUser()
            ->deleteJson("/api/tenant/users/{$this->managementUser->id}/assignments/{$this->company->id}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $count = $this->withinTenant(
            fn () => $this->managementUser->companyAssignments()->count()
        );
        $this->assertSame(0, $count);
    }

    public function test_revoke_unknown_assignment_returns_404(): void
    {
        $this->actingAsManagementUser()
            ->deleteJson("/api/tenant/users/{$this->managementUser->id}/assignments/{$this->company->id}")
            ->assertStatus(404)
            ->assertJsonPath('success', false);
    }

    public function test_users_without_permission_are_forbidden(): void
    {
        [, $intruderToken] = $this->withinTenant(function () {
            $intruder = User::factory()->create([
                'name' => 'No Perms',
                'username' => 'noperms',
                'email' => 'noperms@example.com',
            ]);
            $token = $intruder->createToken('auth_token');
            $token->token->forceFill(['tenant_id' => $this->tenant->id])->save();

            return [$intruder, $token->accessToken];
        });

        $this->withHeader('X-Tenant-ID', $this->tenant->id)
            ->withToken($intruderToken)
            ->getJson('/api/tenant/users')
            ->assertStatus(403);
    }

    public function test_options_lists_roles_and_active_companies(): void
    {
        $this->withinTenant(function () {
            Company::query()->whereKey($this->company->id)->update(['is_active' => true]);
        });

        $response = $this->actingAsManagementUser()
            ->getJson('/api/tenant/users/options')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'roles' => [['id', 'name']],
                    'companies' => [['id', 'name']],
                ],
            ]);

        $this->assertSame($this->company->id, $response->json('data.companies.0.id'));
        $this->assertTrue(
            collect($response->json('data.roles'))->pluck('name')->contains('Manager')
        );
    }

    public function test_options_excludes_inactive_companies(): void
    {
        $this->withinTenant(function () {
            Company::query()->whereKey($this->company->id)->update(['is_active' => false]);
        });

        $this->actingAsManagementUser()
            ->getJson('/api/tenant/users/options')
            ->assertOk()
            ->assertJsonCount(0, 'data.companies');
    }
}
