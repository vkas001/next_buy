<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\UserSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSessionCurrent
{
    /**
     * Handle an incoming request.
     *
     * Runs after `auth:api`. Rejects requests whose OAuth token's
     * `user_sessions` row has been superseded or revoked, enforcing the
     * single-active-session rule server-side.
     *
     * Tokens without a `user_sessions` row (e.g. impersonation) are allowed
     * through.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        $token = $user->token();
        if (! $token) {
            return $next($request);
        }

        $session = UserSession::query()->where('token_id', $token->id)->first();
        if ($session && (! $session->is_current || $session->superseded_at !== null)) {
            return response()->json([
                'success' => false,
                'error' => 'session_superseded',
                'message' => 'Your session was superseded by a new login. Please sign in again.',
            ], 401);
        }

        if ($session && $session->expires_at && $session->expires_at->isPast()) {
            return response()->json([
                'success' => false,
                'error' => 'session_expired',
                'message' => 'Your session has expired. Please sign in again.',
            ], 401);
        }

        return $next($request);
    }
}
