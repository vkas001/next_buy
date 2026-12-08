<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Services\Tenancy\CompanyContextResolver;
use Closure;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Setup\Models\Branch;
use Ibiz\Modules\Setup\Models\CompanyUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenantBusinessContext
{
    /**
     * Tenant setup bootstrap routes that must work before company context exists.
     */
    private const BOOTSTRAP_COMPANY_ROUTE_PATH = 'api/companies';

    /**
     * Roles allowed to bootstrap company setup without preselected company context.
     */
    private const SETUP_CAPABLE_ROLES = [
        'Super Admin',
        'Tenant Admin',
        'Admin',
        'Owner',
    ];

    /**
     * Permissions allowed to bootstrap company setup without preselected company context.
     */
    private const SETUP_CAPABLE_PERMISSIONS = [
        'companies:manage',
        'company_settings:manage',
    ];

    public function __construct(
        protected CompanyContextResolver $companyContextResolver
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! tenancy()->initialized) {
            return $next($request);
        }

        // Management-user administration operates across companies â€” the
        // admin grants access to companies they do not hold yet, so a
        // company_id in this payload selects the assignment target rather
        // than requesting a scope. Skip scope resolution for these routes.
        if ($request->is('api/tenant/users') || $request->is('api/tenant/users/*')) {
            return $next($request);
        }

        // Group consolidated reports are tenant-scope: they fan out over ALL
        // companies server-side, so a stale X-Company-ID header (the frontend
        // attaches the active company automatically) must never activate a
        // single company database here â€” the report service manages the
        // company connection itself.
        if ($request->is('api/tenant/group') || $request->is('api/tenant/group/*')) {
            return $next($request);
        }

        // Account transactions fan out over ALL companies (the account is
        // tenant-shared and its postings live in each company DB), so the
        // service manages the company connection itself — never activate a
        // single company from the (auto-attached) X-Company-ID header.
        if ($request->is('api/tenant/accounts/*/transactions')) {
            return $next($request);
        }

        // 1. Resolve Company ID
        // Priority: Explicit Input > Header. There is no user.company_id
        // fallback â€” management users reach companies via company_assignments.
        $inputCompanyId = $this->resolveId($request, 'company_id', 'input');
        $headerCompanyId = $this->resolveId($request, 'X-Company-ID', 'header');

        $companyId = $inputCompanyId ?: $headerCompanyId;

        $user = $request->user();

        // 2. Security & Validation
        if ($companyId) {
            // Validate existence
            if (! Company::query()->whereKey($companyId)->exists()) {
                return response()->json([
                    'error' => 'Invalid company scope.',
                    'message' => 'No company found with id: '.$companyId.'. Request URL: '.$request->fullUrl(),
                ], 422);
            }

            // Assignment verification: the authenticated management user must
            // hold a company_assignments row (or the tenant-owner bypass flag)
            // for this company. Employees (CompanyUser) are bound by the host
            // company and have no company_assignments â€” skip the check.
            if ($user && ! $user instanceof CompanyUser) {
                $assignmentRole = $user->companyRole((int) $companyId);

                if ($assignmentRole === null && ! $user->can_manage_all_companies) {
                    return response()->json([
                        'error' => 'Company access denied.',
                        'message' => 'You are not assigned to this company.',
                    ], 403);
                }

                // Bind the assignment's Spatie role as the effective role so
                // standard permission:/role: guards evaluate per active company.
                // Bound for THIS REQUEST ONLY â€” never persisted (syncRoles here
                // overwrote the user's stored RBAC state with whichever company
                // was entered last).
                $effectiveRole = $assignmentRole ?? $this->resolveSuperAdminRole();
                if ($effectiveRole !== null) {
                    $currentRole = $user->roles->first();
                    if (! $currentRole || $currentRole->id !== $effectiveRole->id) {
                        $user->setRelation('roles', collect([$effectiveRole]));
                        app(PermissionRegistrar::class)->forgetCachedPermissions();
                    }
                }
            }

            // Activate the per-company database connection BEFORE validating
            // branch/fiscal-year scope â€” those tables live in the company DB.
            try {
                $this->companyContextResolver->resolve((int) $companyId);
            } catch (\Throwable $e) {
                Log::warning('Company context resolution failed', [
                    'company_id' => $companyId,
                    'error' => $e->getMessage(),
                ]);

                // Roll back any partially-applied context (the resolver sets
                // config before the connection is registered) so nothing
                // downstream queries a stale or wrong company database.
                $this->companyContextResolver->clear();

                return response()->json([
                    'error' => 'company_context_unavailable',
                    'message' => 'The company workspace is unavailable because its database could not be activated.',
                ], 422);
            }
        }
        // No company context resolved — this is allowed for safe read/list
        // endpoints. Write/transactional endpoints are gated per-route by
        // their own `permission:` and scope middleware.

        // 3. Resolve Branch ID
        $inputBranchId = $this->resolveId($request, 'branch_id', 'input');
        $headerBranchId = $this->resolveId($request, 'X-Branch-ID', 'header');

        $branchId = $inputBranchId ?: $headerBranchId;

        if ($branchId) {
            // A branch belongs to a company database â€” it can only be
            // validated after a company context has been activated. Querying
            // without one would hit the tenant connection and misresolve.
            if (! $companyId) {
                return response()->json([
                    'error' => 'Invalid branch scope.',
                    'message' => 'A branch cannot be selected without an active company context.',
                ], 422);
            }

            $branch = Branch::query()->whereKey($branchId)->first();

            if (! $branch) {
                return response()->json([
                    'error' => 'Invalid branch scope.',
                    'message' => 'Selected branch does not belong to the selected company.',
                ], 422);
            }

            if (! (bool) $branch->is_active) {
                return response()->json([
                    'error' => 'Invalid branch scope.',
                    'message' => 'Selected branch is inactive.',
                ], 422);
            }

            // Branch scope (company side): employees are restricted to their
            // branch_assignments allowlist (or the can_manage_all_branches
            // bypass). Management users are exempt â€” their per-company role is
            // company-wide and covers every branch (see v2 tenant-users design
            // Â§11.3). Only enforced for CompanyUser (employee) auth.
            if ($user instanceof CompanyUser && ! $user->hasBranchAccess((int) $branchId)) {
                return response()->json([
                    'error' => 'Branch access denied.',
                    'message' => 'You do not have access to this branch.',
                ], 403);
            }
        }

        // 4. Resolve Fiscal Year ID
        $inputFiscalYearId = $this->resolveId($request, 'fiscal_year_id', 'input');
        $headerFiscalYearId = $this->resolveId($request, 'X-Fiscal-Year-ID', 'header');

        $fiscalYearId = $inputFiscalYearId ?: $headerFiscalYearId;

        if ($fiscalYearId) {
            // fiscal_years is CompanyScoped by database (the active company
            // connection), so there is no company_id column to filter on â€”
            // existence against the current connection is the check.
            $fiscalYear = FiscalYear::query()->whereKey($fiscalYearId)->first();
            if (! $fiscalYear) {
                return response()->json([
                    'error' => 'Invalid fiscal year scope.',
                    'message' => $companyId
                        ? 'No fiscal year found with id: '.$fiscalYearId.' for company: '.$companyId.'. Request URL: '.$request->fullUrl()
                        : 'No fiscal year found with id: '.$fiscalYearId.'. Request URL: '.$request->fullUrl(),
                ], 422);
            }

            if (! (bool) $fiscalYear->is_active) {
                return response()->json([
                    'error' => 'Invalid fiscal year scope.',
                    'message' => 'Selected fiscal year is inactive.',
                ], 422);
            }

            if ((bool) $fiscalYear->is_closed) {
                return response()->json([
                    'error' => 'Invalid fiscal year scope.',
                    'message' => 'Selected fiscal year is closed.',
                ], 422);
            }
        }

        // 5. Set Attributes and Merge Parameters
        $request->attributes->set('tenant_company_id', $companyId);
        $request->attributes->set('tenant_branch_id', $branchId);
        $request->attributes->set('tenant_fiscal_year_id', $fiscalYearId);

        config([
            'tenant.company_id' => $companyId,
            'tenant.branch_id' => $branchId,
            'tenant.fiscal_year_id' => $fiscalYearId,
        ]);

        $merge = [];
        if ($companyId && ! $request->has('company_id')) {
            $merge['company_id'] = $companyId;
        }
        if ($branchId && ! $request->json()->has('branch_id') && $request->input('branch_id') === null) {
            $merge['branch_id'] = $branchId;
        }
        if ($fiscalYearId && ! $request->has('fiscal_year_id')) {
            $merge['fiscal_year_id'] = $fiscalYearId;
        }

        if ($merge) {
            $request->merge($merge);
        }

        return $next($request);
    }

    /**
     * Effective role for tenant-owner users (can_manage_all_companies).
     */
    protected function resolveSuperAdminRole(): ?Role
    {
        return Role::query()
            ->where('name', 'Super Admin')
            ->first();
    }

    protected function resolveId(Request $request, string $key, string $source): ?int
    {
        try {
            $value = $source === 'header' ? $request->header($key) : $request->input($key);

            if ($value !== null && $value !== '') {
                return $this->parseId((string) $value, $key);
            }
        } catch (ValidationException $e) {
            throw ValidationException::withMessages([
                strtolower(str_replace('-', '_', $source)) => [$key.' value "'.($value ?? 'null').'" is invalid. '.$e->getMessage()],
            ]);
        }

        return null;
    }

    protected function parseId(string $value, string $source): int
    {
        if (! ctype_digit($value) || (int) $value < 1) {
            throw ValidationException::withMessages([
                strtolower(str_replace('-', '_', $source)) => [$source.' "'.$value.'" must be a positive integer.'],
            ]);
        }

        return (int) $value;
    }

    protected function canBootstrapCompanySetupWithoutScope(Request $request, mixed $user): bool
    {
        if (! $this->isCompanyBootstrapRoute($request)) {
            return false;
        }

        return $this->userIsSetupCapable($user);
    }

    protected function isCompanyBootstrapRoute(Request $request): bool
    {
        if (! in_array($request->method(), ['GET', 'POST'], true)) {
            return false;
        }

        $path = trim($request->path(), '/');

        return $path === self::BOOTSTRAP_COMPANY_ROUTE_PATH;
    }

    protected function userIsSetupCapable(mixed $user): bool
    {
        if (! is_object($user)) {
            return false;
        }

        $hasSetupRole = method_exists($user, 'hasAnyRole')
            ? (bool) $user->hasAnyRole(self::SETUP_CAPABLE_ROLES)
            : false;

        if ($hasSetupRole) {
            return true;
        }

        $hasSetupPermission = method_exists($user, 'hasAnyPermission')
            ? (bool) $user->hasAnyPermission(self::SETUP_CAPABLE_PERMISSIONS)
            : false;

        return $hasSetupPermission;
    }
}
