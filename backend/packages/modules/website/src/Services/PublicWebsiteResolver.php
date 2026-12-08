<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Services;

use App\Models\CentralCompanyDomain;
use App\Models\Company;
use App\Models\Tenant;
use App\Services\Tenancy\CompanyContextResolver;
use App\Support\Modules\ModuleAccess;
use Illuminate\Http\Request;
use Throwable;

/**
 * Resolves an unauthenticated public website request to its owning company.
 *
 * Algorithm (exact match only — no suffix guessing, no request-controlled
 * tenant/company ids):
 *   1. Normalise the request host (lowercase, no port).
 *   2. Look up the CENTRAL `company_domains` row whose `domain` equals the
 *      host exactly.
 *   3. Load that row's tenant and initialize tenancy.
 *   4. Activate the company database connection (CompanyContextResolver).
 *   5. Verify the module is installed for the tenant AND (when a per-company
 *      row exists) enabled for that company.
 *   6. Load the tenant-tier Company row.
 *
 * Any miss returns null; the caller responds with a neutral 404 so unknown
 * hosts can never be used to enumerate tenants, companies, or module state.
 */
class PublicWebsiteResolver
{
    public const MODULE_KEY = 'website';

    public function __construct(
        protected CompanyContextResolver $companyContextResolver,
    ) {}

    public function resolveFromRequest(Request $request): ?array
    {
        return $this->resolve($request->getHost());
    }

    /**
     * @return array{tenant: Tenant, company: Company, company_id: int}|null
     */
    public function resolve(string $host): ?array
    {
        $host = $this->normalizeHost($host);

        if ($host === '') {
            return null;
        }

        $domain = CentralCompanyDomain::query()
            ->where('domain', $host)
            ->first();

        if ($domain === null) {
            return null;
        }

        $tenant = Tenant::find($domain->tenant_id);

        if ($tenant === null) {
            return null;
        }

        $companyId = (int) $domain->company_id;

        try {
            if (! tenancy()->initialized) {
                tenancy()->initialize($tenant);
            } elseif (tenant()?->id !== $tenant->id) {
                // A public request must never re-scope an already-initialized
                // tenant (defensive: prevents cross-tenant reuse of the
                // resolver inside a live tenant request).
                return null;
            }

            $this->companyContextResolver->resolve($companyId);
        } catch (Throwable) {
            return null;
        }

        if (! $this->moduleEnabledFor($tenant, $companyId)) {
            $this->companyContextResolver->clear();

            return null;
        }

        $company = Company::query()->find($companyId);

        if ($company === null || ! (bool) $company->is_active) {
            $this->companyContextResolver->clear();

            return null;
        }

        return [
            'tenant' => $tenant,
            'company' => $company,
            'company_id' => $companyId,
        ];
    }

    /**
     * Public availability check ("module installed for this company") — the
     * public equivalent of EnsureModuleEnabled, but it returns a boolean
     * instead of aborting (403), so the caller can respond with a neutral 404.
     */
    public function moduleEnabledFor(Tenant $tenant, int $companyId): bool
    {
        return ModuleAccess::companyEnabled($tenant, $companyId, self::MODULE_KEY);
    }

    /**
     * Normalise a host header to a bare lowercase hostname.
     */
    protected function normalizeHost(string $host): string
    {
        $host = trim($host);

        if ($host === '') {
            return '';
        }

        $parsed = parse_url($host, PHP_URL_HOST);

        if (is_string($parsed) && $parsed !== '') {
            $host = $parsed;
        }

        return strtolower(rtrim($host, '.'));
    }
}
