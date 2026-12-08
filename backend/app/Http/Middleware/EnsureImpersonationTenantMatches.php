<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Passport\Passport;
use Symfony\Component\HttpFoundation\Response;

class EnsureImpersonationTenantMatches
{
    /**
     * Handle an incoming request.
     *
     * After tenant initialization and auth, validate that an impersonation
     * token's bound tenant matches the currently initialized tenant.
     *
     * Token name format for impersonation:
     *   admin_impersonation:tenant:{tenant_id}:actor:{central_user_id}
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! tenancy()->initialized) {
            return $next($request);
        }

        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        // Only check for Passport-driven API tokens
        $guard = Auth::guard('api');
        if (! method_exists($guard, 'token')) {
            return $next($request);
        }

        $token = $guard->token();
        if (! $token) {
            return $next($request);
        }

        $tokenName = $token->name ?? '';

        // Check if this is an impersonation token by parsing the name
        if (! str_starts_with($tokenName, 'admin_impersonation')) {
            // Normal token — allow
            return $next($request);
        }

        // Extract tenant ID and actor ID from token name:
        // admin_impersonation:tenant:{tenant_id}:actor:{central_user_id}
        $pattern = '/^admin_impersonation:tenant:([a-zA-Z0-9\-_]+)(?::actor:(\d+))?/';
        if (! preg_match($pattern, $tokenName, $matches)) {
            return response()->json([
                'error' => 'Invalid impersonation token format.',
                'message' => 'The impersonation token is malformed. Please request a new impersonation token.',
            ], 403);
        }

        $boundTenantId = $matches[1];
        $currentTenantId = tenant('id');

        if ((string) $boundTenantId !== (string) $currentTenantId) {
            return response()->json([
                'error' => 'Impersonation tenant mismatch.',
                'message' => 'This impersonation token is not valid for the selected tenant. Please request a new impersonation token for the correct tenant.',
            ], 403);
        }

        // Store central actor ID as request attribute for audit logging
        if (isset($matches[2])) {
            $request->attributes->set('impersonated_by_central_user_id', (int) $matches[2]);
        }

        // Store impersonation flag for frontend/audit use
        $request->attributes->set('is_impersonation', true);

        return $next($request);
    }
}
