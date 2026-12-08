<?php

namespace Tests\Feature;

use App\Models\TwoFactorChallenge;
use App\Models\User;
use App\Notifications\TwoFactorCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Passport;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    protected function user(array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'email' => 'owner@example.test',
            'password' => Hash::make('secret123'),
        ], $overrides));
    }

    protected function capturedCode(User $user): string
    {
        $code = null;
        Notification::assertSentTo($user, TwoFactorCode::class, function ($notification) use (&$code) {
            $code = $notification->code;

            return true;
        });
        $this->assertNotNull($code, 'Expected a 2FA code to have been sent.');

        return (string) $code;
    }

    public function test_login_returns_token_when_2fa_disabled(): void
    {
        $user = $this->user();

        $response = $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'secret123',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('requires_2fa', false)
            ->assertJsonStructure(['token', 'token_type', 'user']);
    }

    public function test_login_returns_challenge_token_when_2fa_enabled(): void
    {
        Notification::fake();
        $user = $this->user(['two_factor_enabled' => true]);

        $response = $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'secret123',
        ]);

        $response->assertOk()
            ->assertJsonPath('requires_2fa', true)
            ->assertJsonStructure(['two_factor_token'])
            ->assertJsonMissingPath('token');

        Notification::assertSentTo($user, TwoFactorCode::class);
    }

    public function test_2fa_verify_with_correct_code_returns_token(): void
    {
        Notification::fake();
        $user = $this->user(['two_factor_enabled' => true]);

        $challengeToken = $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'secret123',
        ])->json('two_factor_token');

        $code = $this->capturedCode($user);

        $response = $this->postJson('/api/auth/2fa/verify', [
            'two_factor_token' => $challengeToken,
            'code' => $code,
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('assigned_companies', [])
            ->assertJsonStructure(['token', 'token_type', 'user']);
    }

    public function test_2fa_verify_rejects_wrong_code(): void
    {
        Notification::fake();
        $user = $this->user(['two_factor_enabled' => true]);

        $challengeToken = $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'secret123',
        ])->json('two_factor_token');

        $this->postJson('/api/auth/2fa/verify', [
            'two_factor_token' => $challengeToken,
            'code' => '000000',
        ])->assertStatus(422);
    }

    public function test_2fa_challenge_is_single_use(): void
    {
        Notification::fake();
        $user = $this->user(['two_factor_enabled' => true]);

        $challengeToken = $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'secret123',
        ])->json('two_factor_token');

        $code = $this->capturedCode($user);

        $this->postJson('/api/auth/2fa/verify', [
            'two_factor_token' => $challengeToken,
            'code' => $code,
        ])->assertOk();

        $this->postJson('/api/auth/2fa/verify', [
            'two_factor_token' => $challengeToken,
            'code' => $code,
        ])->assertStatus(422);
    }

    public function test_2fa_verify_rejects_expired_challenge(): void
    {
        Notification::fake();
        $user = $this->user(['two_factor_enabled' => true]);

        $challengeToken = $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'secret123',
        ])->json('two_factor_token');

        $code = $this->capturedCode($user);

        TwoFactorChallenge::query()->update([
            'expires_at' => now()->subMinute(),
        ]);

        $this->postJson('/api/auth/2fa/verify', [
            'two_factor_token' => $challengeToken,
            'code' => $code,
        ])->assertStatus(422);
    }

    public function test_enable_then_login_requires_2fa(): void
    {
        Notification::fake();
        $user = $this->user();
        Passport::actingAs($user);

        $enable = $this->postJson('/api/auth/2fa/enable');
        $enable->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['two_factor_token']);

        $challengeToken = $enable->json('two_factor_token');
        $code = $this->capturedCode($user);

        $this->postJson('/api/auth/2fa/confirm', [
            'two_factor_token' => $challengeToken,
            'code' => $code,
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertTrue($user->fresh()->two_factor_enabled);
        $this->assertNotNull($user->fresh()->two_factor_confirmed_at);

        $login = $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'secret123',
        ]);
        $login->assertOk()->assertJsonPath('requires_2fa', true);
    }

    public function test_enable_refuses_when_already_enabled(): void
    {
        Notification::fake();
        $user = $this->user(['two_factor_enabled' => true]);
        Passport::actingAs($user);

        $this->postJson('/api/auth/2fa/enable')->assertStatus(422);
    }

    public function test_disable_requires_password_and_disables(): void
    {
        $user = $this->user(['two_factor_enabled' => true]);
        Passport::actingAs($user);

        $this->postJson('/api/auth/2fa/disable', [
            'password' => 'wrong-password',
        ])->assertStatus(422);

        $this->postJson('/api/auth/2fa/disable', [
            'password' => 'secret123',
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertFalse($user->fresh()->two_factor_enabled);
        $this->assertNull($user->fresh()->two_factor_confirmed_at);
    }
}
