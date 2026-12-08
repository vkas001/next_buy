<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Tests\TenantTestCase;

class CentralTenantUpdateTest extends TenantTestCase
{
    private function actingAsCentralAdmin(): string
    {
        $centralAdmin = User::create([
            'name' => 'Central Admin',
            'email' => 'central-admin@example.com',
            'password' => bcrypt('secret123'),
            'is_active' => true,
        ]);
        $token = $centralAdmin->createToken('auth_token');
        $token->token->forceFill(['tenant_id' => null])->save();

        return $token->accessToken;
    }

    private function arrangeTenant(): Tenant
    {
        // Reuse the base-class tenant so no extra company databases get
        // provisioned; only the central-row limit under test changes.
        $this->tenant->forceFill(['max_companies' => 1])->save();

        return $this->tenant;
    }

    public function test_update_persists_max_companies(): void
    {
        $tenant = $this->arrangeTenant();
        $token = $this->actingAsCentralAdmin();

        $response = $this->withToken($token)
            ->putJson('/api/central/tenants/'.$tenant->id, [
                'max_companies' => 5,
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.max_companies', 5);

        $this->assertSame(5, Tenant::findOrFail($tenant->id)->max_companies);
    }

    public function test_update_allows_unlimited_max_companies(): void
    {
        $tenant = $this->arrangeTenant();
        $token = $this->actingAsCentralAdmin();

        $response = $this->withToken($token)
            ->putJson('/api/central/tenants/'.$tenant->id, [
                'max_companies' => -1,
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.max_companies', -1);

        $this->assertSame(-1, Tenant::findOrFail($tenant->id)->max_companies);
    }

    public function test_update_rejects_max_companies_below_unlimited(): void
    {
        $tenant = $this->arrangeTenant();
        $token = $this->actingAsCentralAdmin();

        $response = $this->withToken($token)
            ->putJson('/api/central/tenants/'.$tenant->id, [
                'max_companies' => -2,
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['max_companies']);

        $this->assertSame(1, Tenant::findOrFail($tenant->id)->max_companies);
    }
}
