<?php

namespace Tests\Feature;

use App\Models\User;
use Spatie\Permission\Models\Role;
use Tests\TenantTestCase;

class CentralCreatesTenantOwnerTest extends TenantTestCase
{
    public function test_central_created_tenant_user_gets_all_companies_bypass(): void
    {
        // The acting principal is a central administrator (central users
        // table, token without a tenant claim).
        $centralAdmin = User::create([
            'name' => 'Central Admin',
            'email' => 'central-admin@example.com',
            'password' => bcrypt('secret123'),
            'is_active' => true,
        ]);
        $token = $centralAdmin->createToken('auth_token');
        $token->token->forceFill(['tenant_id' => null])->save();

        // createUser assigns "Super Admin" from the tenant DB — seed it the
        // way the tenant seeder would.
        $this->withinTenant(function () {
            Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'api']);
        });

        $response = $this->withToken($token->accessToken)
            ->postJson('/api/central/tenants/test/users', [
                'name' => 'Acme Owner',
                'username' => 'acmeowner',
                'password' => 'password123',
            ]);

        if ($response->status() !== 201) {
            dump('STATUS '.$response->status().' BODY: '.substr((string) $response->content(), 0, 500));
        }

        $response->assertStatus(201)
            ->assertJsonPath('success', true);

        // Load inside the tenant scope AND eager-load roles there: Spatie
        // pivots live in the tenant DB, so lazy-loading after tenancy->end()
        // would read the wrong connection.
        $created = $this->withinTenant(
            fn () => User::query()->where('username', 'acmeowner')->with('roles')->first()
        );

        $this->assertNotNull($created);
        $this->assertTrue((bool) $created->can_manage_all_companies, 'centrally created users must hold the all-companies bypass');
        $this->assertTrue($created->hasRole('Super Admin'));
    }
}
