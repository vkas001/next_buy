<?php

namespace Tests\Feature;

use App\Models\User;
use Spatie\Permission\Models\Role;
use Tests\TenantTestCase;

class TenantSeederAdminLoginTest extends TenantTestCase
{
    public function test_seeded_tenant_admin_can_login_via_domain_header(): void
    {
        // Same domain TenantSeeder binds for tenant1; must stay out of
        // tenancy.central_domains so HostResolver resolves it to the tenant.
        $this->tenant->domains()->firstOrCreate(['domain' => 'tenant1.ibiz2.test']);

        // Mirror TenantSeeder::seedTenantAdmin: admin / password (plaintext,
        // hashed once by the User `hashed` cast), can_manage_all_companies,
        // assigned the Super Admin role.
        $this->withinTenant(function (): void {
            Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'api']);

            User::firstOrCreate(
                ['username' => 'admin'],
                [
                    'name' => 'Tenant Admin',
                    'username' => 'admin',
                    'email' => 'admin@tenant1.local',
                    'password' => 'password',
                    'is_active' => true,
                    'can_manage_all_companies' => true,
                ]
            )->assignRole('Super Admin');
        });

        $this->withHeader('X-Tenant', 'tenant1.ibiz2.test')
            ->postJson('/api/tenant/auth/login', [
                'username' => 'admin',
                'password' => 'password',
            ])
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['token'])
            ->assertJsonPath('user.username', 'admin')
            ->assertJsonPath('roles.0', 'Super Admin')
            ->assertJsonPath('assigned_companies.0.name', 'Test Company');
    }
}
