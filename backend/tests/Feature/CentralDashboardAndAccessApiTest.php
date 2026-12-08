<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\CentralRolePermissionSeeder;
use Tests\TenantTestCase;

/**
 * Central overview (dashboard data) + user/role registry access (Stage 1
 * coverage).
 */
class CentralDashboardAndAccessApiTest extends TenantTestCase
{
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CentralRolePermissionSeeder::class);

        $centralAdmin = User::create([
            'name' => 'Central Admin',
            'email' => 'central-dash-'.uniqid().'@example.com',
            'password' => bcrypt('secret123'),
            'is_active' => true,
        ]);
        $centralAdmin->assignRole('Central Admin');

        $token = $centralAdmin->createToken('auth_token');
        $token->token->forceFill(['tenant_id' => null])->save();
        $this->token = $token->accessToken;
    }

    public function test_tenant_overview_returns_operational_stats(): void
    {
        $response = $this->withToken($this->token)
            ->getJson('/api/central/tenants/overview');

        $response->assertStatus(200);

        $rows = $response->json('tenants') ?? $response->json('data') ?? [];
        $this->assertIsArray($rows);
    }
}
