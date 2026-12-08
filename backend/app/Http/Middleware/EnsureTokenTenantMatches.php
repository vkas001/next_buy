<?php

namespace App\Http\Middleware;

use App\Services\Tenancy\CompanyDatabaseManager;
use Closure;
use Ibiz\Modules\Setup\Models\CompanyUser;
use Illuminate\Http\Request;
use Laravel\Passport\Token;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Enforces the tokenâ†”tenant binding (R1) â€” the fix for v1's C1 cross-tenant
 * account confusion.
 *
 * The authenticated Passport token carries a `tenant_id` claim: NULL for
 * central/platform tokens, otherwise the tenant id it was issued for. This
 * middleware requires that claim to match the request's initialized tenancy:
 *
 * - a central token (NULL) is only valid when tenancy is NOT initialized
 *   (central routes);
 * - a tenant token is only valid while tenancy is initialized to that tenant.
 * - an **employee token** (company_id set) must additionally match the
 *   active company context; the user is re-resolved as a CompanyUser on
 *   the correct company DB to fix the cross-tier id collision (design D3).
 *
 * The token row is resolved from the JWT `jti` claim (the OAuth token id) â€”
 * not `$user->token()` â€” because the Passport guard caches the authenticated
 * user across requests in a long-running process and the transient JWT token
 * would otherwise be stale.
 *
 * Runs after `auth:api` (and, on tenant routes, after `initialize.tenancy.by.header`).
 */
class EnsureTokenTenantMatches
{
    public function __construct(
        protected CompanyDatabaseManager $companyDatabaseManager,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tokenRow = $this->tokenRowFromRequest($request);

        if (! $tokenRow) {
            return $next($request);
        }

        $tokenTenantId = $tokenRow->tenant_id;
        $requestTenantId = tenancy()->initialized ? tenant('id') : null;

        if ($tokenTenantId !== $requestTenantId) {
            return response()->json([
                'success' => false,
                'error' => 'token_tenant_mismatch',
                'message' => 'This token is not valid for the requested tenant or domain.',
            ], 403);
        }

        // Employee token: re-resolve the correct CompanyUser and verify the
        // company context matches. The Passport guard resolved the default
        // (tenant/central) User provider, which may have loaded the wrong row
        // (cross-tier id collision, design D3). The actual token is correct.
        //
        // Skip for broadcast auth requests (channel_name present) — Pusher/Reverb
        // sends no X-Company-ID header, the channel callback already validates
        // tenant access, and company context isn't needed for channel auth.
        $isBroadcastAuth = $request->filled('channel_name');
        if ($tokenRow->company_id !== null && ! $isBroadcastAuth) {
            // The host-derived company context is authoritative for employee
            // realms (design D9); fall back to the explicit header for
            // API clients/tests on non-company hosts.
            $requestCompanyId = (int) (
                config('tenant.company_id')
                ?? $request->header('X-Company-ID')
            );

            if ($requestCompanyId !== (int) $tokenRow->company_id) {
                return response()->json([
                    'success' => false,
                    'error' => 'token_company_mismatch',
                    'message' => 'This token is not valid for the requested company.',
                ], 403);
            }

            try {
                $this->companyDatabaseManager->setCompanyConnection(
                    $requestCompanyId,
                    $tokenTenantId,
                );
                config(['tenant.company_id' => $requestCompanyId]);

                $employee = CompanyUser::on('company')->find($tokenRow->user_id);
                if (! $employee) {
                    return response()->json([
                        'success' => false,
                        'error' => 'employee_not_found',
                        'message' => 'Employee account not found.',
                    ], 401);
                }

                // Rebind the correct user so downstream middleware and
                // controllers operate on the CompanyUser, not the tenant User.
                auth()->setUser($employee);
                $request->setUserResolver(fn () => $employee);
            } catch (Throwable $e) {
                report($e);

                return response()->json([
                    'success' => false,
                    'error' => 'employee_resolution_failed',
                    'message' => 'Failed to resolve employee account.',
                ], 500);
            }
        }

        return $next($request);
    }

    /**
     * Resolve the persisted OAuth token row for the current request.
     *
     * The token id is the JWT `jti` claim; Passport stores it as the row's
     * primary key. Falling back to `$user->token()` for non-bearer paths
     * (e.g. cookie auth) where the guard attached the token to the user.
     */
    protected function tokenRowFromRequest(Request $request): ?Token
    {
        $bearer = $request->bearerToken();
        if ($bearer) {
            $jti = $this->jtiFromJwt($bearer);
            if ($jti) {
                return Token::find($jti);
            }
        }

        $user = $request->user();
        if ($user && ($token = $user->token())) {
            $id = $token->oauth_access_token_id ?? $token->id;

            return $id ? Token::find($id) : null;
        }

        return null;
    }

    protected function jtiFromJwt(string $jwt): ?string
    {
        $parts = explode('.', $jwt);
        if (count($parts) < 2) {
            return null;
        }

        $payload = json_decode(
            base64_decode(strtr($parts[1], '-_', '+/'), true),
            true
        );

        return $payload['jti'] ?? null;
    }
}
