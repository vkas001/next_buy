<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserSession;
use App\Services\Auth\SessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Audit hardening coverage: enum-safe forgot-password (M1), refresh
 * deactivation check + in-place session rotation (M5), rate limiting on
 * the central auth surface (H2), and self-registration gating (M1b —
 * kill-switch plus zero-permission accounts per the RBAC design).
 */
class AuthHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_respects_self_registration_kill_switch(): void
    {
        config(['auth.self_registration' => false]);

        $this->postJson('/api/auth/register', [
            'name' => 'Walk In',
            'email' => 'walkin@example.com',
            'password' => 'sup3r-secret',
            'password_confirmation' => 'sup3r-secret',
        ])->assertStatus(403)
            ->assertJsonPath('error', 'registration_disabled');

        $this->assertSame(0, User::query()->where('email', 'walkin@example.com')->count());
    }

    public function test_registered_user_starts_without_roles_or_permissions(): void
    {
        Notification::fake();

        $response = $this->postJson('/api/auth/register', [
            'name' => 'New User',
            'email' => 'newuser@example.com',
            'password' => 'sup3r-secret',
            'password_confirmation' => 'sup3r-secret',
        ]);

        $response->assertCreated()->assertJsonPath('success', true);

        $user = User::query()->where('email', 'newuser@example.com')->firstOrFail();

        // RBAC design: self-registered accounts land with zero permissions;
        // admins grant access explicitly.
        $this->assertSame(0, $user->roles()->count());
        $this->assertSame(0, $user->permissions()->count());
    }

    public function test_forgot_password_response_does_not_reveal_account_existence(): void
    {
        Notification::fake();

        User::factory()->create(['email' => 'known@example.com']);

        $known = $this->postJson('/api/auth/forgot-password', ['email' => 'known@example.com']);
        $unknown = $this->postJson('/api/auth/forgot-password', ['email' => 'ghost@example.com']);

        $known->assertOk()->assertJsonPath('success', true);
        $unknown->assertOk()->assertJsonPath('success', true);

        // Identical body for both — no 422 / differing message to enumerate on.
        $this->assertSame($known->json('message'), $unknown->json('message'));
    }

    public function test_refresh_rotates_session_in_place(): void
    {
        $user = User::factory()->create();

        $tokenResult = $user->createToken('auth_token');
        $oldTokenId = $tokenResult->token->id;
        $tokenResult->token->forceFill(['tenant_id' => null])->save();

        app(SessionService::class)->createSession((int) $user->id, null, $oldTokenId);

        $response = $this->withToken($tokenResult->accessToken)
            ->postJson('/api/auth/refresh');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['token']);

        // The session row is re-pointed at the new token — no supersede churn.
        $this->assertSame(1, UserSession::query()->where('user_id', $user->id)->count());

        $session = UserSession::query()->where('user_id', $user->id)->first();
        $this->assertNotSame($oldTokenId, $session->token_id);
        $this->assertTrue($session->is_current);
        $this->assertNull($session->superseded_at);
    }

    public function test_refresh_rejects_deactivated_user_with_valid_token(): void
    {
        $user = User::factory()->create();

        $token = $user->createToken('auth_token')->accessToken;

        // Deactivate WITHOUT revoking tokens — revocation on deactivation is
        // best-effort, so refresh must independently refuse inactive accounts.
        User::query()->whereKey($user->id)->update(['is_active' => false]);

        $this->withToken($token)
            ->postJson('/api/auth/refresh')
            ->assertStatus(403)
            ->assertJsonPath('error', 'account_deactivated');
    }

    public function test_central_login_is_rate_limited(): void
    {
        Notification::fake();

        foreach (range(1, 5) as $i) {
            $this->postJson('/api/auth/login', [
                'email' => 'bruteforce@example.com',
                'password' => 'wrong-password-'.$i,
            ])->assertStatus(422);
        }

        $this->postJson('/api/auth/login', [
            'email' => 'bruteforce@example.com',
            'password' => 'wrong-password-6',
        ])->assertStatus(429);
    }
}
