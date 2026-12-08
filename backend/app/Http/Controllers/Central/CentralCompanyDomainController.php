<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Models\CentralCompanyDomain;
use App\Models\Company;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Central admin CRUD for company-bound domains.
 *
 * A hostname may be registered in exactly one of stancl's `domains`
 * (tenant-level) or `company_domains` (company-level) — never both
 * (cross-table exclusivity, enforced at bind time).
 */
class CentralCompanyDomainController extends Controller
{
    public function index(Tenant $tenant, int $company): JsonResponse
    {
        $domains = CentralCompanyDomain::query()
            ->where('tenant_id', $tenant->id)
            ->where('company_id', $company)
            ->orderBy('domain')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $domains,
        ]);
    }

    public function store(Request $request, Tenant $tenant, int $company): JsonResponse
    {
        $validated = $request->validate([
            'domain' => ['required', 'string', 'max:255'],
        ]);

        $domain = strtolower((string) preg_replace('#^https?://#', '', trim($validated['domain'])));

        if (CentralCompanyDomain::query()->where('domain', $domain)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'This domain is already bound to a company.',
            ], 422);
        }

        // Cross-table exclusivity: never the same host as a tenant domain.
        $takenByTenant = DB::connection(config('tenancy.database.central_connection'))
            ->table('domains')->where('domain', $domain)->exists();
        if ($takenByTenant) {
            return response()->json([
                'success' => false,
                'message' => 'This domain is already bound to a tenant.',
            ], 422);
        }

        // Company must belong to the tenant.
        $companyBelongsToTenant = false;
        tenancy()->initialize($tenant);
        try {
            $companyBelongsToTenant = Company::query()->whereKey($company)->exists();
        } finally {
            tenancy()->end();
        }

        if (! $companyBelongsToTenant) {
            return response()->json([
                'success' => false,
                'message' => 'Company does not belong to this tenant.',
            ], 422);
        }

        try {
            $record = CentralCompanyDomain::create([
                'tenant_id' => $tenant->id,
                'company_id' => $company,
                'domain' => $domain,
            ]);

            // Resolution cache: host → {tenant, company} invalidated on bind.
            $this->forgetHostResolution($record->domain);

            return response()->json([
                'success' => true,
                'message' => 'Domain bound to company',
                'data' => $record,
            ], 201);
        } catch (\Throwable $e) {
            Log::error('Failed to bind company domain', [
                'tenant_id' => $tenant->id,
                'company_id' => $company,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to bind domain: '.$e->getMessage(),
            ], 500);
        }
    }

    public function update(Request $request, Tenant $tenant, int $company, int $companyDomain): JsonResponse
    {
        $domain = CentralCompanyDomain::query()
            ->where('tenant_id', $tenant->id)
            ->where('company_id', $company)
            ->find($companyDomain);

        if (! $domain) {
            return response()->json([
                'success' => false,
                'message' => 'Company domain not found for this tenant/company.',
            ], 404);
        }

        $validated = $request->validate([
            'domain' => ['required', 'string', 'max:255'],
        ]);

        $newDomain = strtolower((string) preg_replace('#^https?://#', '', trim($validated['domain'])));

        if ($newDomain === '') {
            return response()->json([
                'success' => false,
                'message' => 'A valid domain is required.',
            ], 422);
        }

        // Uniqueness (excluding this row) + cross-table exclusivity vs tenant
        // `domains` — a hostname may live in exactly one place.
        $takenByAnotherCompany = CentralCompanyDomain::query()
            ->where('domain', $newDomain)
            ->where('id', '!=', $domain->id)
            ->exists();

        if ($takenByAnotherCompany) {
            return response()->json([
                'success' => false,
                'message' => 'This domain is already bound to a company.',
            ], 422);
        }

        $takenByTenant = DB::connection(config('tenancy.database.central_connection'))
            ->table('domains')->where('domain', $newDomain)->exists();

        if ($takenByTenant) {
            return response()->json([
                'success' => false,
                'message' => 'This domain is already bound to a tenant.',
            ], 422);
        }

        try {
            $oldHost = $domain->domain;
            $domain->update(['domain' => $newDomain]);

            $this->forgetHostResolution($oldHost);
            $this->forgetHostResolution($newDomain);

            return response()->json([
                'success' => true,
                'message' => 'Company domain updated',
                'data' => $domain,
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to update company domain', [
                'tenant_id' => $tenant->id,
                'company_id' => $company,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update domain: '.$e->getMessage(),
            ], 500);
        }
    }

    public function destroy(Tenant $tenant, int $company, int $companyDomain): JsonResponse
    {
        $domain = CentralCompanyDomain::query()
            ->where('tenant_id', $tenant->id)
            ->where('company_id', $company)
            ->find($companyDomain);

        if (! $domain) {
            return response()->json([
                'success' => false,
                'message' => 'Company domain not found for this tenant/company.',
            ], 404);
        }

        $host = $domain->domain;

        try {
            $domain->delete();
            $this->forgetHostResolution($host);

            return response()->json([
                'success' => true,
                'message' => 'Domain unbound from company',
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to unbind company domain', [
                'tenant_id' => $tenant->id,
                'company_id' => $company,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to unbind domain: '.$e->getMessage(),
            ], 500);
        }
    }

    protected function forgetHostResolution(string $host): void
    {
        cache()->forget('host_resolution:'.strtolower($host));
    }
}
