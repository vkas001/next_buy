<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Http\Middleware;

use App\Models\CentralCompanyDomain;
use App\Models\Tenant;
use App\Services\Tenancy\CompanyContextResolver;
use App\Support\Modules\ModuleAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Resolves an inbound device request to its owning company from the bound host
 * (never from request input, never from an `X-Tenant` header), activates the
 * company connection, and verifies the module is enabled for that company.
 *
 * Any miss returns one neutral 404 so unknown hosts cannot enumerate tenants,
 * companies or module state. Mirrors the website module's public resolver with
 * the `integrations` module key (plan §3.3).
 */
class ResolveIntegrationHost
{
    public const MODULE_KEY = 'integrations';

    public function __construct(private readonly CompanyContextResolver $companyContextResolver) {}

    public function handle(Request $request, Closure $next): Response
    {
        $host = strtolower(rtrim($request->getHost(), '.'));

        $domain = $host !== ''
            ? CentralCompanyDomain::query()->where('domain', $host)->first()
            : null;

        if ($domain === null) {
            return $this->unavailable();
        }

        $tenant = Tenant::find($domain->tenant_id);

        if ($tenant === null) {
            return $this->unavailable();
        }

        $companyId = (int) $domain->company_id;

        try {
            if (! tenancy()->initialized) {
                tenancy()->initialize($tenant);
            } elseif (tenant()?->id !== $tenant->id) {
                // Never re-scope an already-initialized tenant (defensive).
                return $this->unavailable();
            }

            $this->companyContextResolver->resolve($companyId);
        } catch (Throwable) {
            return $this->unavailable();
        }

        if (! $this->moduleEnabledFor($tenant, $companyId)) {
            $this->companyContextResolver->clear();

            return $this->unavailable();
        }

        $request->attributes->set('integration_tenant', $tenant);
        $request->attributes->set('integration_company_id', $companyId);

        return $next($request);
    }

    public function moduleEnabledFor(Tenant $tenant, int $companyId): bool
    {
        return ModuleAccess::companyEnabled($tenant, $companyId, self::MODULE_KEY);
    }

    private function unavailable(): Response
    {
        return response()->json(['message' => 'workspace unavailable'], 404);
    }
}
