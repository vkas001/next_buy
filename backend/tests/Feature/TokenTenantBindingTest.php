<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TokenTenantBindingTest extends TestCase
{
    use RefreshDatabase;

    private function issueToken(User $user, ?string $tenantId): string
    {
        $result = $user->createToken('auth_token');
        $result->token->forceFill(['tenant_id' => $tenantId])->save();

        return $result->accessToken;
    }

    public function test_central_route_accepts_central_token(): void
    {
        $user = User::factory()->create();
        $token = $this->issueToken($user, null);

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_central_route_rejects_tenant_token(): void
    {
        $user = User::factory()->create();
        $token = $this->issueToken($user, 'tenant-a');

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertStatus(403)
            ->assertJsonPath('error', 'token_tenant_mismatch');
    }

    public function test_central_route_rejects_token_for_unknown_tenant(): void
    {
        $user = User::factory()->create();
        $token = $this->issueToken($user, 'does-not-exist');

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertStatus(403)
            ->assertJsonPath('error', 'token_tenant_mismatch');
    }
}
