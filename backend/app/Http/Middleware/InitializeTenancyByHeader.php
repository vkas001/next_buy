<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Services\Tenancy\HostResolver;
use Closure;
use Illuminate\Http\Request;
use Stancl\Tenancy\Tenancy;
use Symfony\Component\HttpFoundation\Response;

class InitializeTenancyByHeader
{
    public function __construct(
        protected Tenancy $tenancy,
        protected HostResolver $hostResolver,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenantId = $request->header('X-Tenant-ID');
        $tenantDomain = $request->header('X-Tenant');

        if ($tenantId) {
            $tenant = Tenant::find($tenantId);

            if (! $tenant) {
                return response()->json([
                    'error' => 'Tenant not found',
                    'message' => "No tenant found with id: {$tenantId}",
                ], 404);
            }

            $this->tenancy->initialize($tenant);

            return $next($request);
        }

        if (! $tenantDomain) {
            // For API routes using this middleware, tenant identification is required.
            if ($request->is('api/*')) {
                return response()->json([
                    'error' => 'Tenant header is required for tenant routes',
                    'message' => 'Please provide X-Tenant (domain) or X-Tenant-ID (tenant id) header',
                ], 400);
            }

            // For other routes, proceed without tenancy (central)
            return $next($request);
        }

        $resolved = $this->hostResolver->resolve($tenantDomain);

        if ($resolved['realm'] === 'central') {
            return $next($request);
        }

        $tenant = $resolved['tenant'] ?? null;

        if (! $tenant) {
            return response()->json([
                'error' => 'Tenant not found',
                'message' => 'No tenant found for the provided domain.',
            ], 404);
        }

        $this->tenancy->initialize($tenant);

        // Company realm: the bound host supplies the company context BEFORE
        // auth runs. Authority is still enforced later — ResolveTenantBusiness
        // Context verifies the user's assignment to this company (403 for
        // unassigned) and EnsureTokenTenantMatches cross-checks the token.
        if ($resolved['realm'] === 'company') {
            config(['tenant.company_id' => $resolved['company_id']]);
            $request->attributes->set('tenant_company_id', $resolved['company_id']);
            $request->attributes->set('tenant_realm', 'company');
        }

        return $next($request);
    }
}
