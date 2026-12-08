<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Package;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Tests\TenantTestCase;

/**
 * Central subscriptions are derived from tenant package state
 * (GET /api/central/subscriptions).
 */
class CentralSubscriptionApiTest extends TenantTestCase
{
    private string $centralToken;

    private function actingAsCentralAdmin(): void
    {
        $centralAdmin = User::create([
            'name' => 'Central Admin',
            'email' => 'central-sub-'.uniqid().'@example.com',
            'password' => bcrypt('secret123'),
            'is_active' => true,
        ]);

        Permission::firstOrCreate(['name' => 'subscriptions:view', 'guard_name' => 'api']);
        $centralAdmin->givePermissionTo('subscriptions:view');

        $token = $centralAdmin->createToken('auth_token');
        $token->token->forceFill(['tenant_id' => null])->save();
        $this->centralToken = $token->accessToken;
    }

    private function package(): Package
    {
        return Package::create([
            'name' => 'premium',
            'display_name' => 'Premium',
            'price' => 500000,
            'billing_cycle' => 'yearly',
        ]);
    }

    public function test_lists_tenant_subscriptions_derived_from_package_state(): void
    {
        $this->actingAsCentralAdmin();

        $package = $this->package();
        $this->tenant->forceFill([
            'package_id' => $package->id,
            'package_expires_at' => now()->addDays(30),
            'is_active' => true,
        ])->save();

        $response = $this->withToken($this->centralToken)
            ->getJson('/api/central/subscriptions');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.tenant_id', $this->tenant->id)
            ->assertJsonPath('data.0.package_name', 'Premium')
            ->assertJsonPath('data.0.status', 'active');
    }

    public function test_status_reflects_expiry_and_suspension(): void
    {
        $this->actingAsCentralAdmin();

        $package = $this->package();

        $this->tenant->forceFill([
            'package_id' => $package->id,
            'package_expires_at' => now()->addDays(3),
            'is_active' => true,
        ])->save();

        $this->withToken($this->centralToken)
            ->getJson('/api/central/subscriptions?status=expiring')
            ->assertStatus(200)
            ->assertJsonPath('data.0.status', 'expiring_soon');

        $this->tenant->forceFill(['is_active' => false])->save();

        $this->withToken($this->centralToken)
            ->getJson('/api/central/subscriptions?status=suspended')
            ->assertStatus(200)
            ->assertJsonPath('data.0.status', 'suspended');
    }

    public function test_requires_the_subscriptions_view_permission(): void
    {
        $centralAdmin = User::create([
            'name' => 'No Perm',
            'email' => 'noperm-'.uniqid().'@example.com',
            'password' => bcrypt('secret123'),
            'is_active' => true,
        ]);
        $token = $centralAdmin->createToken('auth_token');
        $token->token->forceFill(['tenant_id' => null])->save();

        $this->withToken($token->accessToken)
            ->getJson('/api/central/subscriptions')
            ->assertStatus(403);
    }
}
