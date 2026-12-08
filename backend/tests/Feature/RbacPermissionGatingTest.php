<?php

namespace Tests\Feature;

use App\Http\Requests\StoreCompanyRequest;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Tests\TenantTestCase;

class RbacPermissionGatingTest extends TenantTestCase
{
    protected function noPermissionsUser(): User
    {
        return $this->withinTenant(fn () => User::factory()->create([
            'name' => 'No Perms',
            'username' => 'noperms',
            'email' => 'noperms@example.com',
            'is_active' => true,
        ]));
    }

    /** Authenticate as a given user (bypasses Passport token resolution). */
    protected function actAs(User $user): static
    {
        // EnsureTokenTenantMatches skips when there is no bearer token, so
        // actingAs with the 'api' guard is safe for permission-gating tests.
        return $this->withHeader('X-Tenant-ID', $this->tenant->id)
            ->actingAs($user, 'api');
    }

    public function test_company_list_requires_company_view_permission(): void
    {
        $this->actAs($this->noPermissionsUser())
            ->getJson('/api/tenant/companies')
            ->assertForbidden();
    }

    public function test_full_admin_can_list_companies(): void
    {
        $this->actingAsManagementUser()
            ->getJson('/api/tenant/companies')
            ->assertOk();
    }

    public function test_direct_company_view_permission_is_honored(): void
    {
        // A user holding only `company:view` directly can list companies —
        // the permission (not a role name) is what grants access.
        $user = $this->withinTenant(function () {
            $user = User::factory()->create([
                'name' => 'Viewer',
                'username' => 'viewer',
                'email' => 'viewer@example.com',
                'is_active' => true,
            ]);
            $perm = Permission::firstOrCreate(['name' => 'company:view', 'guard_name' => 'api']);
            $user->givePermissionTo($perm);

            return $user;
        });

        $this->actAs($user)
            ->getJson('/api/tenant/companies')
            ->assertOk();
    }

    public function test_permission_registry_requires_permissions_view(): void
    {
        // Full admin -> 200 with grouped registry.
        $this->actingAsManagementUser()
            ->getJson('/api/tenant/permissions/registry')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['Company' => []]]);

        // No-perms user -> 403.
        $this->actAs($this->noPermissionsUser())
            ->getJson('/api/tenant/permissions/registry')
            ->assertForbidden();
    }

    public function test_company_create_gate_is_permission_driven(): void
    {
        // The StoreCompanyRequest authorize gate checks the new permission
        // string `company:create` (plus legacy fallbacks).
        $this->assertTrue($this->withinTenant(function () {
            $request = StoreCompanyRequest::create('/api/tenant/companies', 'POST', ['name' => 'Gate Co']);
            $request->setUserResolver(fn () => $this->managementUser);
            $request->setContainer($this->app);

            return $request->authorize();
        }));

        $this->assertFalse($this->withinTenant(function () {
            $request = StoreCompanyRequest::create('/api/tenant/companies', 'POST', ['name' => 'Denied Co']);
            $request->setUserResolver(fn () => $this->noPermissionsUser());
            $request->setContainer($this->app);

            return $request->authorize();
        }));
    }
}
