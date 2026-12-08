<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Subscription package gate (subscription-design §2.2 / §3).
 *
 * Distinct states:
 * - suspended (`is_active = false`) → full block.
 * - expired (past the grace window) → read-only: safe methods pass, writes 403.
 * - grace (past expiry, inside grace window) → read-write, flagged.
 * - active → pass.
 *
 * Auth + renewal-surfacing routes are exempt so an expired tenant can still
 * sign in, view its package state, and renew.
 */
class CheckTenantPackage
{
    /**
     * @var array<int, string>
     */
    protected array $exempt = [
        'api/tenant/auth',
        'api/tenant/auth/*',
        'api/tenant/package',
        'api/tenant/profile',
        'api/bootstrap/*',
    ];

    /**
     * @var array<int, string>
     */
    protected array $safeMethods = ['GET', 'HEAD', 'OPTIONS'];

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = tenant();

        if (! $tenant) {
            return response()->json([
                'error' => 'Tenant not found',
            ], 404);
        }

        $exempt = $request->is(...$this->exempt);

        if ($tenant->isSuspended() && ! $exempt) {
            return response()->json([
                'error' => 'This account is suspended. Please contact support.',
                'package_status' => 'suspended',
            ], 403);
        }

        if ($tenant->isExpired() && ! $exempt && ! in_array($request->method(), $this->safeMethods, true)) {
            return response()->json([
                'error' => 'Your subscription has expired. The account is read-only until renewed.',
                'package_status' => 'read_only',
                'current_package' => $tenant->package?->display_name,
                'message' => 'Renew your subscription to continue making changes.',
            ], 403);
        }

        $response = $next($request);

        $response->headers->set(
            'X-Subscription-Status',
            $tenant->isExpired() ? 'read_only' : ($tenant->inGrace() ? 'grace' : 'active'),
        );

        return $response;
    }
}
