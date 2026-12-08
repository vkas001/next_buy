<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Lock-screen unlock: POST /api/auth/verify-password confirms the authenticated
 * user's password without issuing a token or touching the single-active-session
 * rule (re-login would 409; confirm-session would broadcast a forced sign-out).
 */
class VerifyPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_verify_password_succeeds_with_the_current_password(): void
    {
        $user = User::factory()->create(['password' => 'secret-pass-123']);
        $token = $user->createToken('auth_token')->accessToken;

        $this->withToken($token)
            ->postJson('/api/auth/verify-password', ['password' => 'secret-pass-123'])
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_verify_password_rejects_a_wrong_password(): void
    {
        $user = User::factory()->create(['password' => 'secret-pass-123']);
        $token = $user->createToken('auth_token')->accessToken;

        $this->withToken($token)
            ->postJson('/api/auth/verify-password', ['password' => 'not-the-password'])
            ->assertStatus(422)
            ->assertJsonPath('error', 'invalid_password');
    }

    public function test_verify_password_requires_a_password_field(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('auth_token')->accessToken;

        $this->withToken($token)
            ->postJson('/api/auth/verify-password', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    public function test_verify_password_requires_authentication(): void
    {
        $this->postJson('/api/auth/verify-password', ['password' => 'whatever'])
            ->assertStatus(401);
    }
}
