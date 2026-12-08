<?php

namespace App\Services\Auth;

use App\Models\TwoFactorChallenge;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Creates and verifies one-time email-OTP challenges for two-factor auth.
 * The plaintext code is only ever returned once (to send the mail) and is
 * stored as a bcrypt hash; the lookup token is a high-entropy random string.
 */
class TwoFactorService
{
    /**
     * Create a new 2FA challenge and return the lookup token + plaintext code.
     *
     * @param  array{ip_address?: string|null, user_agent?: string|null}  $meta
     * @return array{token: string, code: string}
     */
    public function createChallenge(int $userId, ?string $tenantId, array $meta = []): array
    {
        $code = (string) random_int(100000, 999999);
        $token = Str::random(64);

        TwoFactorChallenge::create([
            'user_id' => $userId,
            'tenant_id' => $tenantId,
            'token' => $token,
            'code_hash' => Hash::make($code),
            'ip_address' => $meta['ip_address'] ?? null,
            'user_agent' => $meta['user_agent'] ?? null,
            'expires_at' => now()->addMinutes((int) config('auth.two_factor.code_ttl_minutes', 10)),
        ]);

        return ['token' => $token, 'code' => $code];
    }

    /**
     * Consume a challenge if the token + code are valid and unexpired.
     * Returns the challenge (already marked consumed) or null on failure.
     */
    public function verify(string $token, string $code): ?TwoFactorChallenge
    {
        $challenge = TwoFactorChallenge::query()
            ->where('token', $token)
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->first();

        if ($challenge === null || ! Hash::check($code, $challenge->code_hash)) {
            return null;
        }

        $challenge->update(['consumed_at' => now()]);

        return $challenge;
    }
}
