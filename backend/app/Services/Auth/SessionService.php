<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Events\SessionStateChanged;
use App\Models\User;
use App\Models\UserSession;
use Illuminate\Support\Facades\Log;
use Laravel\Passport\Token;
use Throwable;

/**
 * Manages the single-active-session lifecycle for the auth flow.
 *
 * One `is_current` session row exists per (user, tenant, company) realm.
 * Creating a new session supersedes any previously active session and, when
 * requested, the matching OAuth access tokens are revoked server-side.
 */
class SessionService
{
    public const SESSION_TTL_HOURS = 24;

    /**
     * Resolve the realm key for a tenant + optional company.
     *
     * The key is used inside Pusher channel names (`session.{realm}.{userId}`),
     * which may not contain a colon, so the company realm uses `_c` instead.
     *
     *   central        → "central"
     *   tenant         → "<tenant_id>"
     *   company        → "<tenant_id>_c<company_id>"
     */
    public function realm(?string $tenantId = null, ?int $companyId = null): string
    {
        if ($tenantId === null) {
            return 'central';
        }

        return $companyId !== null ? "{$tenantId}_c{$companyId}" : $tenantId;
    }

    /**
     * Get the active session for the given user in the given realm, or null.
     */
    public function currentSession(int $userId, ?string $tenantId, ?int $companyId = null): ?UserSession
    {
        return UserSession::query()
            ->forUser($userId)
            ->forTenant($tenantId)
            ->forCompany($companyId)
            ->current()
            ->first();
    }

    /**
     * Touch `last_active_at` on the active session for the given realm.
     */
    public function touchCurrent(int $userId, ?string $tenantId, ?int $companyId = null): void
    {
        UserSession::query()
            ->forUser($userId)
            ->forTenant($tenantId)
            ->forCompany($companyId)
            ->current()
            ->update(['last_active_at' => now()]);
    }

    /**
     * Create a new active session, superseding any existing active session
     * for the same (user, tenant, company) realm first.
     *
     * @param  array{device_label?: string|null, ip_address?: string|null, user_agent?: string|null}  $meta
     */
    public function createSession(int $userId, ?string $tenantId, string $tokenId, array $meta = [], ?int $companyId = null): UserSession
    {
        UserSession::query()
            ->forUser($userId)
            ->forTenant($tenantId)
            ->forCompany($companyId)
            ->current()
            ->update([
                'is_current' => false,
                'superseded_at' => now(),
            ]);

        return UserSession::create([
            'user_id' => $userId,
            'tenant_id' => $tenantId,
            'company_id' => $companyId,
            'token_id' => $tokenId,
            'device_label' => $meta['device_label'] ?? null,
            'ip_address' => $meta['ip_address'] ?? null,
            'user_agent' => $meta['user_agent'] ?? null,
            'last_active_at' => now(),
            'is_current' => true,
            'expires_at' => now()->addHours(self::SESSION_TTL_HOURS),
        ]);
    }

    /**
     * Issue a Passport personal access token bound to the given realm and
     * create its session row. Returns the plaintext bearer token.
     *
     * @param  array{device_label?: string|null, ip_address?: string|null, user_agent?: string|null}  $meta
     */
    public function issueToken(
        User $user,
        ?string $tenantId,
        array $meta = [],
        ?int $companyId = null,
        string $tokenName = 'auth_token',
    ): string {
        $tokenResult = $user->createToken($tokenName);
        $accessToken = $tokenResult->accessToken;

        $tokenResult->token->forceFill([
            'tenant_id' => $tenantId,
            'company_id' => $companyId,
        ])->save();

        $this->createSession((int) $user->id, $tenantId, $tokenResult->token->id, $meta, $companyId);

        return $accessToken;
    }

    /**
     * Issue a fresh token for an existing session and re-point that session's
     * row at it instead of superseding/recreating (used by /auth/refresh).
     *
     * Falls back to createSession when no row matches (e.g. tokens without a
     * session, such as impersonation).
     *
     * @param  array{device_label?: string|null, ip_address?: string|null, user_agent?: string|null}  $meta
     */
    public function rotateToken(User $user, ?string $tenantId, ?string $oldTokenId, array $meta = [], ?int $companyId = null): string
    {
        $tokenResult = $user->createToken('auth_token');
        $accessToken = $tokenResult->accessToken;

        $tokenResult->token->forceFill([
            'tenant_id' => $tenantId,
            'company_id' => $companyId,
        ])->save();

        if ($oldTokenId !== null) {
            $rotated = UserSession::query()
                ->forUser((int) $user->id)
                ->forTenant($tenantId)
                ->forCompany($companyId)
                ->where('token_id', $oldTokenId)
                ->update([
                    'token_id' => $tokenResult->token->id,
                    'device_label' => $meta['device_label'] ?? null,
                    'ip_address' => $meta['ip_address'] ?? null,
                    'last_active_at' => now(),
                    'expires_at' => now()->addHours(self::SESSION_TTL_HOURS),
                ]);

            if ($rotated) {
                return $accessToken;
            }
        }

        $this->createSession((int) $user->id, $tenantId, $tokenResult->token->id, $meta, $companyId);

        return $accessToken;
    }

    /**
     * Revoke every session owned by the user and revoke the matching OAuth
     * access tokens. When `$allRealms` is false only the given realm is
     * touched. Failures are logged, never propagated.
     */
    public function revokeAllForUser(int $userId, ?string $tenantId = null, bool $allRealms = false, ?int $companyId = null): void
    {
        try {
            $realms = $allRealms
                ? UserSession::query()->forUser($userId)->pluck('tenant_id', 'company_id')
                    ->map(fn (?int $cid, ?string $tid) => $this->realm($tid, $cid))
                    ->unique()
                    ->values()
                    ->all()
                : [$this->realm($tenantId, $companyId)];

            $user = User::find($userId);
            if ($user) {
                $query = $user->tokens();
                if (! $allRealms) {
                    $query->where('tenant_id', $tenantId);
                    if ($companyId !== null) {
                        $query->where('company_id', $companyId);
                    }
                }

                $query->update(['revoked' => true]);
            }

            $query = UserSession::query()->forUser($userId);
            if (! $allRealms) {
                $query->forTenant($tenantId);
                if ($companyId !== null) {
                    $query->forCompany($companyId);
                }
            }

            $query->update([
                'is_current' => false,
                'superseded_at' => now(),
            ]);

            foreach ($realms as $realm) {
                $this->notifySessionChanged(
                    $realm === 'central' ? null : $realm,
                    $userId,
                    'revoked',
                    'Your session was superseded by a new login.',
                );
            }
        } catch (Throwable $exception) {
            Log::warning('Failed to revoke sessions for user.', [
                'user_id' => $userId,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Revoke a single session and its OAuth access token by token id.
     */
    public function revokeToken(string $tokenId): void
    {
        $session = UserSession::where('token_id', $tokenId)->first();

        UserSession::where('token_id', $tokenId)->update([
            'is_current' => false,
            'superseded_at' => now(),
        ]);

        Token::where('id', $tokenId)->update(['revoked' => true]);

        if ($session) {
            $this->notifySessionChanged(
                $session->tenant_id,
                (int) $session->user_id,
                'revoked',
                'Your session was revoked.',
            );
        }
    }

    /**
     * Broadcast a session-state change to the affected client's channel.
     * Failures are logged, never propagated — session enforcement stays in the
     * EnsureSessionCurrent middleware regardless of the realtime layer.
     */
    public function notifySessionChanged(?string $tenantId, int $userId, string $event, string $message): void
    {
        try {
            SessionStateChanged::dispatch(
                realm: $this->realm($tenantId),
                userId: $userId,
                event: $event,
                message: $message,
            );
        } catch (Throwable $exception) {
            Log::warning('Failed to broadcast session state change.', [
                'user_id' => $userId,
                'event' => $event,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * List the session rows for the given user in the given realm.
     *
     * @return list<array{id: int, device_label: string|null, ip_address: string|null, last_active_at: string|null, is_current: bool, created_at: string|null}>
     */
    public function listSessions(int $userId, ?string $tenantId, ?int $companyId = null): array
    {
        return UserSession::query()
            ->forUser($userId)
            ->forTenant($tenantId)
            ->forCompany($companyId)
            ->get(['id', 'device_label', 'ip_address', 'last_active_at', 'is_current', 'created_at'])
            ->toArray();
    }
}
