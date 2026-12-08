<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BroadcastAuthTest extends TestCase
{
    use RefreshDatabase;

    private function issueToken(User $user, ?string $tenantId = null): string
    {
        $result = $user->createToken('auth_token');
        $result->token->forceFill(['tenant_id' => $tenantId])->save();

        return $result->accessToken;
    }

    public function test_broadcast_auth_requires_authentication(): void
    {
        $this->postJson('/api/broadcasting/auth', [
            'socket_id' => '123.456',
            'channel_name' => 'private-central.tenants',
        ])->assertUnauthorized();
    }

    public function test_central_user_can_authorize_central_tenants_channel(): void
    {
        $user = User::factory()->create();
        $token = $this->issueToken($user, null);

        $this->withToken($token)
            ->postJson('/api/broadcasting/auth', [
                'socket_id' => '123.456',
                'channel_name' => 'private-central.tenants',
            ])
            ->assertOk()
            ->assertJsonPath('auth', function (string $auth) {
                return str_contains($auth, ':');
            });
    }

    public function test_unknown_tenant_channel_returns_404(): void
    {
        $user = User::factory()->create();
        $token = $this->issueToken($user, null);

        $this->withToken($token)
            ->postJson('/api/broadcasting/auth', [
                'socket_id' => '123.456',
                'channel_name' => 'private-tenant.does-not-exist',
            ])
            ->assertStatus(404);
    }

    public function test_tenant_bound_token_rejected_for_central_tenants_channel(): void
    {
        $user = User::factory()->create();
        $token = $this->issueToken($user, 'tenant-a');

        $this->withToken($token)
            ->postJson('/api/broadcasting/auth', [
                'socket_id' => '123.456',
                'channel_name' => 'private-central.tenants',
            ])
            ->assertStatus(403)
            ->assertJsonPath('error', 'token_tenant_mismatch');
    }

    public function test_user_can_authorize_own_user_channel(): void
    {
        $user = User::factory()->create();
        $token = $this->issueToken($user, null);

        $this->withToken($token)
            ->postJson('/api/broadcasting/auth', [
                'socket_id' => '123.456',
                'channel_name' => "private-user.{$user->id}",
            ])
            ->assertOk()
            ->assertJsonPath('auth', function (string $auth) {
                return str_contains($auth, ':');
            });
    }

    public function test_user_cannot_authorize_another_users_channel(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $token = $this->issueToken($user, null);

        $this->withToken($token)
            ->postJson('/api/broadcasting/auth', [
                'socket_id' => '123.456',
                'channel_name' => "private-user.{$other->id}",
            ])
            ->assertForbidden();
    }

    public function test_user_can_authorize_own_session_channel(): void
    {
        $user = User::factory()->create();
        $token = $this->issueToken($user, null);

        $this->withToken($token)
            ->postJson('/api/broadcasting/auth', [
                'socket_id' => '123.456',
                'channel_name' => "private-session.central.{$user->id}",
            ])
            ->assertOk()
            ->assertJsonPath('auth', function (string $auth) {
                return str_contains($auth, ':');
            });
    }

    public function test_user_cannot_authorize_another_users_session_channel(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $token = $this->issueToken($user, null);

        $this->withToken($token)
            ->postJson('/api/broadcasting/auth', [
                'socket_id' => '123.456',
                'channel_name' => "private-session.central.{$other->id}",
            ])
            ->assertForbidden();
    }

    public function test_tenant_bound_token_rejected_for_central_session_channel(): void
    {
        $user = User::factory()->create();
        $token = $this->issueToken($user, 'tenant-a');

        $this->withToken($token)
            ->postJson('/api/broadcasting/auth', [
                'socket_id' => '123.456',
                'channel_name' => "private-session.central.{$user->id}",
            ])
            ->assertStatus(403)
            ->assertJsonPath('error', 'token_tenant_mismatch');
    }
}
