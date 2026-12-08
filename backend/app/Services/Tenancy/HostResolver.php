<?php

namespace App\Services\Tenancy;

use App\Models\CentralCompanyDomain;
use App\Models\Tenant;

/**
 * Resolves a host (or `X-Tenant` header value) into a realm:
 *
 *   central  → the platform/app host (config `tenancy.central_domains`)
 *   tenant   → a tenant's own domain (stancl `domains` table)
 *   company  → a company-bound domain (central `company_domains` table)
 *   unknown  → nothing matched
 *
 * Host resolution runs before tenancy is initialized, so it only reads the
 * central database. The returned tenant (if any) is used to initialize
 * tenancy; for the company realm an early company context is also set.
 */
class HostResolver
{
    /**
     * @return array{realm: 'central'|'tenant'|'company'|'unknown', tenant?: Tenant, company_id?: int}
     */
    public function resolve(?string $tenantDomain): array
    {
        if (! $tenantDomain) {
            return ['realm' => 'central'];
        }

        $parsedDomain = parse_url($tenantDomain, PHP_URL_HOST) ?: $tenantDomain;
        $parsedPort = parse_url($tenantDomain, PHP_URL_PORT) ?: null;

        if ($this->isCentralDomain($parsedDomain, $parsedPort)) {
            return ['realm' => 'central'];
        }

        $tenant = Tenant::whereHas('domains', function ($query) use ($parsedDomain) {
            $query->where('domain', $parsedDomain);
        })->first();

        if ($tenant) {
            return ['realm' => 'tenant', 'tenant' => $tenant];
        }

        $companyDomain = CentralCompanyDomain::query()
            ->where('domain', $parsedDomain)
            ->first();

        if ($companyDomain) {
            $tenant = Tenant::find($companyDomain->tenant_id);
            if ($tenant) {
                return [
                    'realm' => 'company',
                    'tenant' => $tenant,
                    'company_id' => $companyDomain->company_id,
                ];
            }
        }

        return ['realm' => 'unknown'];
    }

    /**
     * True when the domain+port combo is a central (non-tenant) endpoint.
     *
     * Mirrors InitializeTenancyByHeader::isCentralDomain: domain must be in
     * `tenancy.central_domains`; when `central_ports` is configured and a port
     * is present, that port must be central too.
     */
    protected function isCentralDomain(string $domain, ?string $port): bool
    {
        $centralDomains = config('tenancy.central_domains', []);
        $centralPorts = config('tenancy.central_ports', []);

        if (! in_array($domain, $centralDomains)) {
            return false;
        }

        if (empty($centralPorts)) {
            return true;
        }

        if ($port !== null) {
            return in_array((int) $port, $centralPorts);
        }

        return true;
    }
}
