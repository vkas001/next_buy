<?php

namespace App\Http\Controllers;

use App\Events\TenantDatabaseProvisioned;
use App\Events\TenantListUpdated;
use App\Http\Requests\SearchPanRequest;
use App\Http\Resources\TenantResource;
use App\Models\Company;
use App\Models\CompanyAssignment;
use App\Models\Package;
use App\Models\Tenant;
use App\Models\Tenant\CompanyCategory;
use App\Models\User;
use App\Services\Accounting\CompanyAccountingBootstrapService;
use App\Services\Api\QueryResolver;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\SessionService;
use App\Services\Company\CompanyInitialSetupService;
use App\Services\Ird\IrdPanService;
use App\Services\Subscription\LimitEnforcer;
use App\Services\Tenancy\CompanyDatabaseManager;
use App\Services\Tenancy\TenantDatabaseManager;
use App\Services\Tenancy\TenantProvisioningService;
use Ibiz\Modules\Masters\Services\TaxCategoryDefaultService;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Stancl\Tenancy\Exceptions\TenantDatabaseAlreadyExistsException;

class TenantController extends Controller
{
    public function __construct(
        protected QueryResolver $queryResolver,
        protected CompanyDatabaseManager $companyDatabaseManager,
        protected TenantDatabaseManager $tenantDatabaseManager,
        protected TenantProvisioningService $tenantProvisioningService
    ) {}

    /**
     * Display a listing of tenants.
     */
    public function index(Request $request)
    {
        try {
            $query = Tenant::query();

            if ($this->queryResolver->wants('related', $request)) {
                $query->with(['package', 'domains']);
            }

            // Filter by active status
            if ($request->has('is_active')) {
                $query->where('is_active', $request->boolean('is_active'));
            }

            // Filter by package
            if ($request->has('package_id')) {
                $query->where('package_id', $request->package_id);
            }

            // Search by tenant ID or name
            if ($search = $this->queryResolver->searchTerm($request)) {
                $query->where(function ($q) use ($search) {
                    $q->where('id', 'like', '%'.$search.'%')
                        ->orWhereRaw("JSON_UNQUOTE(JSON_EXTRACT(data, '$.name')) LIKE ?", ['%'.$search.'%']);
                });
            }

            // Pagination
            if ($this->queryResolver->wantsAllData($request)) {
                $tenants = $query->get();
            } else {
                $tenants = $query->paginate($request->integer('per_page', 20));
            }

            return TenantResource::collection($tenants);
        } catch (\Exception $e) {
            Log::error('Failed to fetch tenants', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while fetching tenants.',
                'data' => null,
            ], 500);
        }
    }

    /**
     * Store a newly created tenant.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|string|max:255|unique:tenants,id|alpha_dash',
            'package_id' => 'required|exists:packages,id',
            'domain' => 'nullable|string|max:255|unique:domains,domain',
            'package_expires_at' => 'required|date|after:today',
            'is_active' => 'boolean',
            'max_companies' => 'nullable|integer|min:-1',
            'name' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        // Get package details
        $package = Package::findOrFail($request->package_id);

        $previousTenantScope = [
            'company_id' => config('tenant.company_id'),
            'branch_id' => config('tenant.branch_id'),
            'fiscal_year_id' => config('tenant.fiscal_year_id'),
        ];
        $previousRequestScope = [];
        foreach (['tenant_company_id', 'tenant_branch_id', 'tenant_fiscal_year_id'] as $attribute) {
            $previousRequestScope[$attribute] = [
                'exists' => $request->attributes->has($attribute),
                'value' => $request->attributes->get($attribute),
            ];
            $request->attributes->remove($attribute);
        }

        config([
            'tenant.company_id' => null,
            'tenant.branch_id' => null,
            'tenant.fiscal_year_id' => null,
        ]);

        try {
            set_time_limit(300);

            $tenantId = $request->id;

            // Explicit DB provisioning with progress events
            event(new TenantDatabaseProvisioned($tenantId, 'creating', 'Creating tenant database...'));
            $this->tenantDatabaseManager->create($tenantId);

            event(new TenantDatabaseProvisioned($tenantId, 'migrating', 'Running tenant migrations...'));
            $this->tenantDatabaseManager->migrate($tenantId);

            event(new TenantDatabaseProvisioned($tenantId, 'seeding', 'Seeding tenant data...'));
            $this->tenantDatabaseManager->seed($tenantId);

            event(new TenantDatabaseProvisioned($tenantId, 'complete', 'Tenant database ready'));

            // Create tenant model record. Suppress Stancl model events because
            // the DB has already been provisioned manually above Ã¢â‚¬â€ the
            // TenantCreated listener would re-run CreateDatabase/Migrate/Seed
            // and throw TenantDatabaseAlreadyExistsException.
            $tenant = Tenant::withoutEvents(function () use ($request, $tenantId, $package) {
                $tenant = Tenant::create([
                    'id' => $tenantId,
                    'name' => $request->name,
                    'package_id' => $request->package_id,
                    'package_expires_at' => $request->package_expires_at,
                    'is_active' => $request->input('is_active', true),
                    'max_users' => $package->max_users,
                    'max_companies' => $request->input('max_companies', $package->max_companies ?? 1),
                    'max_storage_mb' => $package->max_storage_mb,
                ]);

                if ($request->filled('domain')) {
                    $tenant->domains()->create([
                        'domain' => $request->domain,
                    ]);
                } else {
                    $tenant->domains()->create([
                        'domain' => $tenant->id.'.'.env('CENTRAL_DOMAIN', '127.0.0.1:8000'),
                    ]);
                }

                return $tenant;
            });

            $tenant->load(['package', 'domains']);

            // Seed installed_app_modules rows for every active system module so
            // the OS manifest exposes bundled apps immediately (idempotent).
            $this->tenantProvisioningService->installSystemModulesForTenant($tenant->id);

            AuditLogger::logEvent('central', 'tenant_created', null, null, [], [
                'tenant_id' => $tenant->id,
                'name' => $request->name,
                'package_id' => $request->package_id,
                'domain' => $tenant->domains->first()?->domain,
            ]);

            // Broadcast tenant list update
            event(new TenantListUpdated('created', (int) $tenant->id));

            return response()->json([
                'success' => true,
                'message' => 'Tenant created successfully',
                'data' => new TenantResource($tenant),
            ], 201);
        } catch (TenantDatabaseAlreadyExistsException $e) {
            $dbName = config('tenancy.database.prefix', 'ibiz_').$request->id.config('tenancy.database.suffix', '');

            Log::warning('Tenant creation failed - database already exists', [
                'tenant_id' => $request->id, 'database' => $dbName,
            ]);

            $this->dropTenantDatabase($request->id);

            Tenant::withoutEvents(function () use ($request) {
                Tenant::where('id', $request->id)->delete();
            });

            // Do not echo the database name back to the client.
            return response()->json([
                'success' => false,
                'message' => 'A tenant database for this ID already exists. Please choose a different tenant ID.',
            ], 409);
        } catch (\Throwable $e) {
            Log::error('Tenant creation failed', [
                'tenant_id' => $request->id,
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            $this->dropTenantDatabase($request->id);

            Tenant::withoutEvents(function () use ($request) {
                Tenant::where('id', $request->id)->delete();
            });

            // Generic message â€” exception details (which can include database
            // names) stay in the log only.
            return response()->json([
                'success' => false,
                'message' => 'Failed to create tenant due to an internal error. Please try again.',
                'data' => null,
            ], 500);
        } finally {
            config([
                'tenant.company_id' => $previousTenantScope['company_id'],
                'tenant.branch_id' => $previousTenantScope['branch_id'],
                'tenant.fiscal_year_id' => $previousTenantScope['fiscal_year_id'],
            ]);

            foreach ($previousRequestScope as $attribute => $state) {
                if ($state['exists']) {
                    $request->attributes->set($attribute, $state['value']);
                } else {
                    $request->attributes->remove($attribute);
                }
            }
        }
    }

    /**
     * Display the specified tenant.
     */
    public function show(string $id)
    {
        $tenant = Tenant::with(['package.packageFeatures', 'domains'])->findOrFail($id);

        return new TenantResource($tenant);
    }

    /**
     * Update the specified tenant.
     */
    public function update(Request $request, string $id)
    {
        $tenant = Tenant::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'package_id' => 'sometimes|exists:packages,id',
            'package_expires_at' => 'nullable|date',
            'is_active' => 'boolean',
            'name' => 'nullable|string|max:255',
            'max_users' => 'nullable|integer|min:-1',
            'max_companies' => 'nullable|integer|min:-1',
            'max_storage_mb' => 'nullable|integer|min:-1',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $before = [
            'package_id' => $tenant->package_id,
            'package_expires_at' => $tenant->package_expires_at?->toISOString(),
            'is_active' => $tenant->is_active,
            'max_users' => $tenant->max_users,
            'max_companies' => $tenant->max_companies,
            'max_storage_mb' => $tenant->max_storage_mb,
        ];

        // If package is being changed, update limits
        if ($request->has('package_id') && $request->package_id !== $tenant->package_id) {
            $package = Package::findOrFail($request->package_id);
            $tenant->max_users = $package->max_users;
            $tenant->max_companies = $package->max_companies;
            $tenant->max_storage_mb = $package->max_storage_mb;
        }

        // Update tenant
        $tenant->update($request->only([
            'package_id',
            'package_expires_at',
            'is_active',
            'max_users',
            'max_companies',
            'max_storage_mb',
            'name',
        ]));

        $tenant->load(['package', 'domains']);

        AuditLogger::logEvent('central', 'tenant_updated', null, null, $before, [
            'package_id' => $tenant->package_id,
            'package_expires_at' => $tenant->package_expires_at?->toISOString(),
            'is_active' => $tenant->is_active,
            'max_users' => $tenant->max_users,
            'max_companies' => $tenant->max_companies,
            'max_storage_mb' => $tenant->max_storage_mb,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Tenant updated successfully',
            'data' => new TenantResource($tenant),
        ]);
    }

    /**
     * Change tenant package (upgrade/downgrade).
     */
    public function changePackage(Request $request, string $id)
    {
        $tenant = Tenant::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'package_id' => 'required|exists:packages,id',
            'package_expires_at' => 'nullable|date|after:today',
            'extend_expiration' => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $package = Package::findOrFail($request->package_id);

        $fromPackageId = $tenant->package_id;

        // Update package and limits
        $tenant->package_id = $request->package_id;
        $tenant->max_users = $package->max_users;
        $tenant->max_companies = $package->max_companies ?? $tenant->max_companies;
        $tenant->max_storage_mb = $package->max_storage_mb;

        // Handle expiration
        if ($request->has('package_expires_at')) {
            $tenant->package_expires_at = $request->package_expires_at;
        } elseif ($request->boolean('extend_expiration', true)) {
            // Extend by billing cycle
            $extension = match ($package->billing_cycle) {
                'monthly' => now()->addMonth(),
                'yearly' => now()->addYear(),
                'lifetime' => null,
                default => now()->addMonth(),
            };
            $tenant->package_expires_at = $extension;
        }

        $tenant->save();
        $tenant->load(['package.packageFeatures', 'domains']);

        AuditLogger::logEvent('central', 'tenant_package_changed', null, null, [
            'package_id' => $fromPackageId,
        ], [
            'package_id' => $tenant->package_id,
            'package_expires_at' => $tenant->package_expires_at?->toISOString(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Package changed successfully',
            'data' => new TenantResource($tenant),
        ]);
    }

    /**
     * Extend tenant package expiration.
     */
    public function extendExpiration(Request $request, string $id)
    {
        $tenant = Tenant::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'days' => 'required_without:expires_at|integer|min:1',
            'expires_at' => 'required_without:days|date|after:today',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $beforeExpiry = $tenant->package_expires_at?->toISOString();

        if ($request->has('expires_at')) {
            $tenant->package_expires_at = $request->expires_at;
        } else {
            $currentExpiration = $tenant->package_expires_at ?? now();
            $tenant->package_expires_at = $currentExpiration->addDays($request->days);
        }

        $tenant->save();
        $tenant->load(['package', 'domains']);

        AuditLogger::logEvent('central', 'tenant_expiration_extended', null, null, [
            'package_expires_at' => $beforeExpiry,
        ], [
            'package_expires_at' => $tenant->package_expires_at?->toISOString(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Package expiration extended successfully',
            'data' => new TenantResource($tenant),
        ]);
    }

    /**
     * Update tenant custom data.
     */
    public function updateData(Request $request, string $id)
    {
        $tenant = Tenant::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'data' => 'required|array',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $tenant->data = array_merge($tenant->data ?? [], $request->data);
        $tenant->save();

        return response()->json([
            'success' => true,
            'message' => 'Tenant data updated successfully',
            'data' => new TenantResource($tenant),
        ]);
    }

    /**
     * Provision a tenant: create company + superadmin user + assign role.
     * Runs entirely in tenant context under the central admin's token.
     */
    public function provision(Request $request, string $id)
    {
        $validator = Validator::make($request->all(), [
            'company_name' => 'required|string|max:255',
            'company_alias' => 'nullable|string|max:255',
            'company_email' => 'nullable|email|max:255',
            'company_phone' => 'nullable|string|max:50',
            'company_city' => 'nullable|string|max:100',
            'company_state' => 'nullable|string|max:100',
            'company_date_type' => 'nullable|in:AD,BS',
            'company_category' => 'nullable|string|max:100',
            'admin_name' => 'nullable|string|max:255',
            'admin_username' => 'required|string|max:255',
            'admin_email' => 'nullable|email|max:255',
            'admin_password' => 'required|string|min:8|confirmed',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $tenant = Tenant::findOrFail($id);

        if (! $tenant->is_active) {
            return response()->json(['message' => 'Tenant is inactive.'], 403);
        }

        tenancy()->initialize($tenant);

        try {
            $previousTenantScope = [
                'company_id' => config('tenant.company_id'),
                'branch_id' => config('tenant.branch_id'),
                'fiscal_year_id' => config('tenant.fiscal_year_id'),
            ];
            $previousRequestScope = [];
            foreach (['tenant_company_id', 'tenant_branch_id', 'tenant_fiscal_year_id'] as $attribute) {
                $previousRequestScope[$attribute] = [
                    'exists' => $request->attributes->has($attribute),
                    'value' => $request->attributes->get($attribute),
                ];
            }

            // Create or reuse company inside tenant DB (idempotent)
            $company = Company::withoutGlobalScope('tenant_filter')
                ->where('name', $request->company_name)
                ->first();

            if (! $company) {
                $company = Company::create([
                    'name' => $request->company_name,
                    'alias' => $request->company_alias,
                    'email' => $request->company_email,
                    'phone_number' => $request->company_phone,
                    'city' => $request->company_city,
                    'state' => $request->company_state,
                    'date_type' => $request->input('company_date_type', 'AD'),
                    'category' => $request->input('company_category'),
                ]);
            }

            // Provision the company's own database (per-company tier).
            $this->companyDatabaseManager->provision((int) $company->id, $id, $company->name);

            // Set company context BEFORE initial setup so CompanyScoped models
            // resolve to the company connection (not tenant).
            config([
                'tenant.company_id' => $company->id,
            ]);

            // Ensure default tax categories exist for the new company
            $taxCategoryService = app(TaxCategoryDefaultService::class);
            $taxCategoryCount = $taxCategoryService->ensureForCompany($company);

            // Auto-create default branch, fiscal year, and full accounting bootstrap
            $initialSetupService = app(CompanyInitialSetupService::class);
            try {
                $setupResult = $initialSetupService->ensureTransactionReady($company);
                $branchCreated = true;
                $fiscalYearCreated = true;
            } catch (\Throwable) {
                $bootstrapService = app(CompanyAccountingBootstrapService::class);
                $setupResult = $bootstrapService->ensureForCompany($company);
                $branchCreated = false;
                $fiscalYearCreated = false;
            }

            config([
                'tenant.branch_id' => null,
                'tenant.fiscal_year_id' => null,
            ]);
            $request->attributes->set('tenant_company_id', $company->id);
            $request->attributes->remove('tenant_branch_id');
            $request->attributes->remove('tenant_fiscal_year_id');

            // Build email if not provided
            $email = $request->admin_email
                ?: Str::slug($request->admin_username).'_'.$company->id.'@tenant.local';

            $user = $this->resolveProvisioningAdmin($request->admin_username, $email);

            if (! $user) {
                $user = User::create([
                    'name' => $request->admin_name ?? $request->admin_username,
                    'username' => $request->admin_username,
                    'email' => $email,
                    'password' => Hash::make($request->admin_password),
                ]);
            } else {
                $user->forceFill([
                    'name' => $request->admin_name ?? $request->admin_username,
                    'password' => Hash::make($request->admin_password),
                ])->save();
            }

            // Assign Super Admin role (roles seeded by RolePermissionSeeder)
            if ($superAdminRole = $this->resolveTenantRole('Super Admin')) {
                $user->syncRoles([$superAdminRole]);
            }

            // The provisioned admin is the tenant owner: manages every company
            // of this tenant, and is assigned to the provisioned company.
            $user->forceFill(['can_manage_all_companies' => true])->save();
            CompanyAssignment::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'company_id' => $company->id,
                ],
                ['role_id' => $superAdminRole?->id ?? $user->roles->first()?->id]
            );

            config([
                'tenant.company_id' => $previousTenantScope['company_id'],
                'tenant.branch_id' => $previousTenantScope['branch_id'],
                'tenant.fiscal_year_id' => $previousTenantScope['fiscal_year_id'],
            ]);
            foreach ($previousRequestScope as $attribute => $state) {
                if ($state['exists']) {
                    $request->attributes->set($attribute, $state['value']);
                } else {
                    $request->attributes->remove($attribute);
                }
            }

            tenancy()->end();

            return response()->json([
                'success' => true,
                'message' => 'Tenant provisioned successfully. Company, default branch, fiscal year, admin user, and accounting setup created.',
                'data' => [
                    'company_id' => $company->id,
                    'company_name' => $company->name,
                    'user_id' => $user->id,
                    'username' => $user->username,
                    'email' => $user->email,
                    'tax_categories_setup' => $taxCategoryCount,
                ],
                'setup_required' => [
                    'branch' => $branchCreated ? 'Default branch "Head Office" created.' : 'Branch creation failed. Create one via Tenant Setup Wizard.',
                    'fiscal_year' => $fiscalYearCreated ? 'Default fiscal year created.' : 'Fiscal year creation failed. Create one via Tenant Setup Wizard.',
                    'context' => 'Select the company, branch, and fiscal year before accessing ERP modules.',
                ],
            ], 201);
        } catch (ValidationException $e) {
            $this->restoreScopeAfterProvisioning($request, $previousTenantScope ?? null, $previousRequestScope ?? []);
            tenancy()->end();

            return response()->json([
                'success' => false,
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error('Provisioning failed', [
                'tenant_id' => $id,
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            if (isset($previousTenantScope, $previousRequestScope)) {
                config([
                    'tenant.company_id' => $previousTenantScope['company_id'],
                    'tenant.branch_id' => $previousTenantScope['branch_id'],
                    'tenant.fiscal_year_id' => $previousTenantScope['fiscal_year_id'],
                ]);
                foreach ($previousRequestScope as $attribute => $state) {
                    if ($state['exists']) {
                        $request->attributes->set($attribute, $state['value']);
                    } else {
                        $request->attributes->remove($attribute);
                    }
                }
            }
            tenancy()->end();

            // Generic message â€” exception details (which can include database
            // names) stay in the log only.
            return response()->json([
                'message' => 'Tenant provisioning failed due to an internal error. Please try again.',
            ], 500);
        }
    }

    /**
     * Restore the tenant-scope config and request attributes that provisioning
     * stashed before mutating them.
     *
     * @param  array{company_id: mixed, branch_id: mixed, fiscal_year_id: mixed}|null  $previousTenantScope
     * @param  array<string, array{exists: bool, value: mixed}>  $previousRequestScope
     */
    protected function restoreScopeAfterProvisioning(
        Request $request,
        ?array $previousTenantScope,
        array $previousRequestScope
    ): void {
        config([
            'tenant.company_id' => $previousTenantScope['company_id'] ?? null,
            'tenant.branch_id' => $previousTenantScope['branch_id'] ?? null,
            'tenant.fiscal_year_id' => $previousTenantScope['fiscal_year_id'] ?? null,
        ]);

        foreach ($previousRequestScope as $attribute => $state) {
            if ($state['exists']) {
                $request->attributes->set($attribute, $state['value']);
            } else {
                $request->attributes->remove($attribute);
            }
        }
    }

    /**
     * Provision only the tenant-tier database (create, migrate, seed).
     * Used for re-provisioning a tenant whose DB is missing or incomplete.
     */
    public function provisionTenantDb(string $id)
    {
        $tenant = Tenant::findOrFail($id);

        try {
            $this->tenantDatabaseManager->provision($id);

            return response()->json([
                'success' => true,
                'message' => 'Tenant database provisioned successfully',
            ], 201);
        } catch (\Throwable $e) {
            Log::error('Tenant DB provisioning failed', [
                'tenant_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Tenant database provisioning failed due to an internal error. Please try again.',
            ], 500);
        }
    }

    /**
     * Impersonate a tenant ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â issue a token for the tenant's first Super Admin.
     * Central admin only. No tenant credentials required.
     */
    public function impersonate(string $id)
    {
        $tenant = Tenant::findOrFail($id);

        if (! $tenant->is_active) {
            return response()->json(['message' => 'Tenant is inactive and cannot be accessed.'], 403);
        }

        tenancy()->initialize($tenant);

        try {
            $superAdminRole = $this->resolveTenantRole('Super Admin');

            $user = $superAdminRole
                ? User::role($superAdminRole)->first()
                : null;

            $user = $user ?? User::first();

            if (! $user) {
                tenancy()->end();

                return response()->json(['message' => 'No users found in this tenant.'], 404);
            }

            $centralUserId = request()->user()?->id ?? 'unknown';
            $tokenName = 'admin_impersonation:tenant:'.$tenant->id.':actor:'.$centralUserId;
            $tokenResult = $user->createToken($tokenName);
            // Stamp the tenant claim so `ensure.token.tenant.matches` accepts
            // the impersonation token on this tenant and rejects it anywhere
            // else (same rule as ordinary tenant tokens).
            $tokenResult->token->forceFill(['tenant_id' => $tenant->id])->save();
            $token = $tokenResult->accessToken;

            $data = [
                'access_token' => $token,
                'token_type' => 'Bearer',
                'tenant_id' => $tenant->id,
                'tenant_name' => $tenant->name ?? $tenant->id,
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username ?? $user->email,
                    'email' => $user->email,
                ],
            ];

            tenancy()->end();

            return response()->json(['success' => true, 'data' => $data]);
        } catch (\Throwable $e) {
            tenancy()->end();

            Log::error('Tenant impersonation failed', [
                'tenant_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['message' => 'Impersonation failed due to an internal error. Please try again.'], 500);
        }
    }

    /**
     * Delete tenant (soft delete or force delete).
     */
    public function destroy(Request $request, string $id)
    {
        $tenant = Tenant::findOrFail($id);

        // Optionally delete tenant database
        if ($request->boolean('delete_database', false)) {
            // This will trigger the tenant database deletion via events
            $tenant->delete();

            return response()->json([
                'success' => true,
                'message' => 'Tenant and database deleted successfully',
            ]);
        }

        // Just deactivate
        $tenant->is_active = false;
        $tenant->save();

        return response()->json([
            'success' => true,
            'message' => 'Tenant deactivated successfully',
        ]);
    }

    /**
     * Get the profile of the current tenant.
     */
    public function profile()
    {
        $tenant = tenant();

        if (! $tenant) {
            return response()->json(['message' => 'Tenant not found.'], 404);
        }

        $tenant->load(['package.packageFeatures', 'domains']);

        return new TenantResource($tenant);
    }

    /**
     * Resolve the provisioning admin account by username ONLY. A different
     * row must never be adopted just because it holds the target email â€” a
     * previous orWhere-based lookup could match an unrelated user and then
     * overwrite their password during provisioning.
     *
     * Returns null when the username is unknown and the email is free.
     *
     * @throws ValidationException when the email collides with a foreign account
     */
    protected function resolveProvisioningAdmin(string $username, string $email): ?User
    {
        $user = User::where('username', $username)->first();

        if (! $user && User::where('email', $email)->exists()) {
            throw ValidationException::withMessages([
                'admin_email' => ['The admin email is already in use by another account.'],
            ]);
        }

        return $user;
    }

    /**
     * Resolve a tenant role without relying on the current auth guard.
     */
    protected function resolveTenantRole(string $roleName): ?Role
    {
        return Role::query()
            ->where('name', $roleName)
            ->whereIn('guard_name', ['web', 'api'])
            ->orderByRaw("CASE guard_name WHEN 'web' THEN 0 WHEN 'api' THEN 1 ELSE 2 END")
            ->first();
    }

    public function users(string $tenantId)
    {
        $tenant = Tenant::findOrFail($tenantId);
        tenancy()->initialize($tenant);
        try {
            $users = User::with(['companyAssignments.company', 'companyAssignments.role'])
                ->get()
                ->map(fn ($u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'username' => $u->username,
                    'email' => $u->email,
                    'is_active' => (bool) $u->is_active,
                    'can_manage_all_companies' => (bool) $u->can_manage_all_companies,
                    'assignments' => $u->companyAssignments->map(fn ($a) => [
                        'company_id' => $a->company_id,
                        'company_name' => $a->company?->name,
                        'role_id' => $a->role_id,
                        'role' => $a->role?->name,
                    ]),
                    'created_at' => $u->created_at,
                    'updated_at' => $u->updated_at,
                ]);
            tenancy()->end();

            return response()->json(['success' => true, 'data' => $users]);
        } catch (\Throwable $e) {
            tenancy()->end();

            return response()->json(['message' => 'Failed to load users: '.$e->getMessage()], 500);
        }
    }

    public function createUser(Request $request, string $tenantId)
    {
        $tenant = Tenant::findOrFail($tenantId);
        // Initialize tenancy BEFORE validating: the username uniqueness rule
        // must run against the tenant users table (the central users table
        // has no username column).
        tenancy()->initialize($tenant);

        try {
            $validator = Validator::make($request->all(), [
                'name' => 'required|string|max:255',
                'username' => 'required|string|max:255|unique:users,username',
                'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')],
                'password' => 'required|string|min:8',
                'company_id' => 'nullable|integer',
            ]);
            if ($validator->fails()) {
                tenancy()->end();

                return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
            }

            if ($blocked = app(LimitEnforcer::class)->denial($tenant, 'max_users', User::on('tenant')->count())) {
                tenancy()->end();

                return $blocked;
            }

            $email = $request->email ?? Str::slug($request->username).'@tenant.local';

            // Centrally-created users are tenant owners: they hold the
            // all-companies bypass so every company (present and future) is
            // enterable without per-company assignments.
            $user = User::withoutTenantScopeForce(function () use ($request, $email) {
                return User::create([
                    'name' => $request->name,
                    'username' => $request->username,
                    'email' => $email,
                    'password' => Hash::make($request->password),
                    'is_active' => true,
                    'can_manage_all_companies' => true,
                ]);
            });

            if ($role = $this->resolveTenantRole('Super Admin')) {
                $user->syncRoles([$role]);
            }

            AuditLogger::logEvent('central', 'tenant_user_created', null, null, [], [
                'tenant_id' => $tenantId,
                'user_id' => $user->id,
                'username' => $user->username,
            ]);

            tenancy()->end();

            return response()->json([
                'success' => true,
                'message' => 'Tenant admin created successfully',
                'data' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                ],
            ], 201);
        } catch (\Throwable $e) {
            tenancy()->end();

            Log::error('Tenant admin user creation failed', [
                'tenant_id' => $tenantId,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['message' => 'Failed to create the user due to an internal error. Please try again.'], 500);
        }
    }

    public function resetPassword(Request $request, string $tenantId, string $userId)
    {
        $validator = Validator::make($request->all(), [
            'password' => 'required|string|min:8',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $tenant = Tenant::findOrFail($tenantId);
        tenancy()->initialize($tenant);
        try {
            $user = User::findOrFail($userId);
            $user->password = Hash::make($request->password);
            $user->save();

            try {
                app(SessionService::class)->revokeAllForUser((int) $user->id, $tenantId, false);
            } catch (\Throwable $e) {
                Log::warning('Failed to revoke sessions on tenant password reset', ['error' => $e->getMessage()]);
            }

            AuditLogger::logEvent('central', 'tenant_password_reset', null, null, [], [
                'tenant_id' => $tenantId,
                'user_id' => $user->id,
            ]);

            tenancy()->end();

            return response()->json([
                'success' => true,
                'message' => 'Password reset successfully',
            ]);
        } catch (\Throwable $e) {
            tenancy()->end();

            Log::error('Tenant password reset failed', [
                'tenant_id' => $tenantId,
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['message' => 'Failed to reset the password due to an internal error. Please try again.'], 500);
        }
    }

    public function forcePasswordChange(string $tenantId, string $userId)
    {
        $tenant = Tenant::findOrFail($tenantId);
        tenancy()->initialize($tenant);
        try {
            $user = User::findOrFail($userId);

            if (! Schema::hasColumn('users', 'must_change_password')) {
                tenancy()->end();

                return response()->json([
                    'success' => false,
                    'message' => 'Force password change not supported ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â the users table lacks a must_change_password column. Use the password reset endpoint instead.',
                ], 400);
            }

            $user->must_change_password = true;
            $user->save();

            AuditLogger::logEvent('central', 'tenant_force_password_change', null, null, [], [
                'tenant_id' => $tenantId,
                'user_id' => $user->id,
            ]);

            tenancy()->end();

            return response()->json([
                'success' => true,
                'message' => 'User will be prompted to change password on next login.',
            ]);
        } catch (\Throwable $e) {
            tenancy()->end();

            return response()->json(['message' => 'Failed: '.$e->getMessage()], 500);
        }
    }

    public function updateUserStatus(Request $request, string $tenantId, string $userId)
    {
        $validator = Validator::make($request->all(), [
            'is_active' => 'required|boolean',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $tenant = Tenant::findOrFail($tenantId);
        tenancy()->initialize($tenant);
        try {
            $user = User::findOrFail($userId);
            $before = ['is_active' => $user->is_active];
            $user->is_active = $request->boolean('is_active');
            $user->save();

            if (! $request->boolean('is_active')) {
                try {
                    app(SessionService::class)->revokeAllForUser((int) $user->id, $tenantId, true);
                } catch (\Throwable $e) {
                    Log::warning('Failed to revoke sessions on tenant user deactivation', ['error' => $e->getMessage()]);
                }
            }

            AuditLogger::logEvent('central', 'tenant_user_status_changed', null, null, $before, [
                'is_active' => $user->is_active,
                'tenant_id' => $tenantId,
                'user_id' => $user->id,
            ]);

            tenancy()->end();

            return response()->json([
                'success' => true,
                'message' => $user->is_active ? 'User activated' : 'User deactivated',
                'data' => ['is_active' => (bool) $user->is_active],
            ]);
        } catch (\Throwable $e) {
            tenancy()->end();

            return response()->json(['message' => 'Failed: '.$e->getMessage()], 500);
        }
    }

    public function setupSummary(string $tenantId)
    {
        $tenant = Tenant::findOrFail($tenantId);
        tenancy()->initialize($tenant);
        try {
            $companies = Company::query()->orderBy('name')->get(['id', 'name', 'is_active']);
            $usersCount = User::count();

            // Branches, fiscal years and operational data are CompanyScoped
            // by database â€” they live in each company DB (no company_id
            // columns), so per-company stats require activating that
            // company's connection rather than joining on the tenant one.
            $totals = [
                'branches_count' => 0,
                'fiscal_years_count' => 0,
                'accounts_count' => 0,
                'items_count' => 0,
                'document_templates_count' => 0,
                'sale_types_count' => 0,
                'document_number_sequences_count' => 0,
            ];

            $companyRows = $companies->map(function (Company $c) use ($tenant, &$totals) {
                $row = [
                    'id' => $c->id,
                    'name' => $c->name,
                    'is_active' => (bool) $c->is_active,
                    'branches_count' => 0,
                    'fiscal_years_count' => 0,
                    'current_fiscal_year' => null,
                ];

                try {
                    if (! $this->companyDatabaseManager->exists((int) $c->id, $tenant->id)) {
                        return $row;
                    }

                    $this->companyDatabaseManager->setCompanyConnection((int) $c->id, $tenant->id);

                    $conn = DB::connection('company');
                    $schema = Schema::connection('company');

                    $row['branches_count'] = $schema->hasTable('branches') ? $conn->table('branches')->count() : 0;

                    if ($schema->hasTable('fiscal_years')) {
                        $fy = $conn->table('fiscal_years');
                        $row['fiscal_years_count'] = (clone $fy)->count();
                        $current = (clone $fy)->where('is_current', true)->first();
                        $row['current_fiscal_year'] = $current->name ?? null;
                    }

                    foreach (
                        [
                            'accounts_count' => 'company_accounts',
                            'items_count' => 'items',
                            'document_templates_count' => 'document_templates',
                            'sale_types_count' => 'sale_types',
                            'document_number_sequences_count' => 'document_number_sequences',
                        ] as $key => $table
                    ) {
                        $count = $schema->hasTable($table) ? $conn->table($table)->count() : 0;
                        $totals[$key] += $count;
                    }

                    $totals['branches_count'] += $row['branches_count'];
                    $totals['fiscal_years_count'] += $row['fiscal_years_count'];
                } catch (\Throwable) {
                    // Unreachable/partially provisioned company DB â€” report zeros.
                }

                return $row;
            });

            $setupSummary = array_merge([
                'companies_count' => $companies->count(),
                'companies' => $companyRows,
                'users_count' => $usersCount,
            ], $totals);

            tenancy()->end();

            return response()->json(['success' => true, 'data' => $setupSummary]);
        } catch (\Throwable $e) {
            tenancy()->end();

            return response()->json(['message' => 'Failed to load setup summary: '.$e->getMessage()], 500);
        }
    }

    public function health(string $tenantId)
    {
        $tenant = Tenant::findOrFail($tenantId);
        $checks = [];

        $checks[] = ['key' => 'tenant_record', 'label' => 'Tenant record', 'status' => 'pass', 'message' => 'Tenant record exists'];

        $domainCount = $tenant->domains()->count();
        $checks[] = [
            'key' => 'domain',
            'label' => 'Domain',
            'status' => $domainCount > 0 ? 'pass' : 'warning',
            'message' => $domainCount > 0 ? $domainCount.' domain(s) configured' : 'No domains configured',
        ];

        $packageActive = $tenant->isPackageActive();
        $checks[] = [
            'key' => 'package',
            'label' => 'Package',
            'status' => $packageActive ? 'pass' : 'fail',
            'message' => $packageActive ? 'Package active until '.($tenant->package_expires_at?->format('Y-m-d') ?? 'lifetime') : 'Package expired or not active',
        ];

        try {
            tenancy()->initialize($tenant);

            $dbConnected = true;
            try {
                DB::connection('tenant')->getPdo();
            } catch (\Throwable $e) {
                $dbConnected = false;
            }
            $checks[] = [
                'key' => 'tenant_database',
                'label' => 'Tenant database',
                'status' => $dbConnected ? 'pass' : 'fail',
                'message' => $dbConnected ? 'Database connection OK' : 'Cannot connect to tenant database',
            ];

            if ($dbConnected) {
                $usersTableExists = Schema::hasTable('users');
                $checks[] = [
                    'key' => 'users_table',
                    'label' => 'Users table',
                    'status' => $usersTableExists ? 'pass' : 'fail',
                    'message' => $usersTableExists ? 'Users table exists' : 'Users table missing',
                ];

                $adminExists = $usersTableExists ? User::count() > 0 : false;
                $checks[] = [
                    'key' => 'admin_user',
                    'label' => 'Admin user',
                    'status' => $adminExists ? 'pass' : 'warning',
                    'message' => $adminExists ? 'At least one user exists' : 'No users found in tenant',
                ];

                $companyExists = Schema::hasTable('companies') ? Company::count() > 0 : false;
                $checks[] = [
                    'key' => 'company',
                    'label' => 'Company setup',
                    'status' => $companyExists ? 'pass' : 'warning',
                    'message' => $companyExists ? 'Company configured' : 'No company configured',
                ];
            }

            tenancy()->end();
        } catch (\Throwable $e) {
            $checks[] = [
                'key' => 'tenant_database',
                'label' => 'Tenant database',
                'status' => 'fail',
                'message' => 'Could not initialize tenant database: '.$e->getMessage(),
            ];
        }

        $failCount = count(array_filter($checks, fn ($c) => $c['status'] === 'fail'));
        $warnCount = count(array_filter($checks, fn ($c) => $c['status'] === 'warning'));
        $overallStatus = $failCount > 0 ? 'critical' : ($warnCount > 0 ? 'warning' : 'healthy');

        return response()->json([
            'success' => true,
            'data' => [
                'status' => $overallStatus,
                'tenant_id' => $tenantId,
                'tenant_name' => $tenant->name ?? $tenant->id,
                'is_active' => (bool) $tenant->is_active,
                'checks' => $checks,
            ],
        ]);
    }

    /**
     * Add a company to an existing tenant from the central admin.
     * Provisions the company database and runs default setup (tax categories,
     * default branch, fiscal year, accounting bootstrap).
     */
    public function centralAddCompany(Request $request, string $tenantId)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:companies,name',
            'alias' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'phone_number' => 'nullable|string|max:50',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'date_type' => 'nullable|in:AD,BS',
            'address_line_1' => 'nullable|string|max:255',
            'tax_number' => 'nullable|string|max:255',
            'tin' => 'nullable|string|max:255',
            'website' => 'nullable|url|max:255',
            // Company type: must be a key from the tenant's own category
            // catalog. Resolved inside the tenant context below, so this rule
            // is validated after tenancy initializes.
            'category' => 'nullable|string|max:100',
            'is_active' => 'boolean',
            'branch' => 'nullable|array',
            'branch.name' => 'required_with:branch|string|max:255',
            'branch.code' => 'nullable|string|max:50',
            'branch.city' => 'nullable|string|max:255',
            'branch.state' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $tenant = Tenant::findOrFail($tenantId);

        if (! $tenant->is_active) {
            return response()->json(['message' => 'Tenant is inactive.'], 403);
        }

        if (! $tenant->canAddCompany()) {
            return response()->json([
                'success' => false,
                'message' => 'Company limit reached. The package allows '.$tenant->max_companies.' companies.',
            ], 403);
        }

        tenancy()->initialize($tenant);

        // The category catalog lives in the tenant DB, so validate the key
        // here (after tenancy init) rather than in the pre-init validator.
        $category = $request->input('category');
        if (is_string($category) && $category !== '') {
            $valid = CompanyCategory::query()
                ->where('key', $category)
                ->where('is_active', true)
                ->exists();

            if (! $valid) {
                tenancy()->end();

                return response()->json([
                    'success' => false,
                    'errors' => ['category' => ['The selected company type is invalid.']],
                ], 422);
            }
        }

        try {
            $previousTenantScope = [
                'company_id' => config('tenant.company_id'),
                'branch_id' => config('tenant.branch_id'),
                'fiscal_year_id' => config('tenant.fiscal_year_id'),
            ];

            // Create company inside tenant DB
            $company = Company::create([
                'name' => $request->name,
                'alias' => $request->alias,
                'email' => $request->email,
                'phone_number' => $request->phone_number,
                'city' => $request->city,
                'state' => $request->state,
                'address_line_1' => $request->address_line_1,
                'tax_number' => $request->tax_number,
                'tin' => $request->tin,
                'website' => $request->website,
                'date_type' => $request->input('date_type', 'AD'),
                'category' => $request->input('category'),
                'is_active' => $request->boolean('is_active', true),
            ]);

            // Provision the company's own database (per-company tier).
            $this->companyDatabaseManager->provision((int) $company->id, $tenantId, $company->name);

            // Set company context BEFORE initial setup so CompanyScoped models
            // resolve to the company connection (not tenant).
            config(['tenant.company_id' => $company->id]);

            // Ensure default tax categories exist for the new company
            app(TaxCategoryDefaultService::class)->ensureForCompany($company);

            // Auto-create default branch, fiscal year, and accounting bootstrap
            $branchCreated = true;
            $fiscalYearCreated = true;
            try {
                app(CompanyInitialSetupService::class)->ensureTransactionReady($company);
            } catch (\Throwable) {
                $branchCreated = false;
                $fiscalYearCreated = false;
            }

            // If a custom branch payload was provided, create it instead of the default.
            if ($request->filled('branch')) {
                $branchData = $request->input('branch');
                $branchData['company_id'] = $company->id;
                $branchData['is_main'] = $branchData['is_main'] ?? true;
                $branchData['is_active'] = $branchData['is_active'] ?? true;
                Branch::create($branchData);
            }

            config([
                'tenant.company_id' => $previousTenantScope['company_id'],
                'tenant.branch_id' => $previousTenantScope['branch_id'],
                'tenant.fiscal_year_id' => $previousTenantScope['fiscal_year_id'],
            ]);

            tenancy()->end();

            return response()->json([
                'success' => true,
                'message' => 'Company created and database provisioned successfully',
                'data' => [
                    'company_id' => $company->id,
                    'company_name' => $company->name,
                ],
                'setup_required' => [
                    'branch' => $branchCreated ? 'Default branch "Head Office" created.' : 'Branch creation failed.',
                    'fiscal_year' => $fiscalYearCreated ? 'Default fiscal year created.' : 'Fiscal year creation failed.',
                ],
            ], 201);
        } catch (\Throwable $e) {
            Log::error('Central company creation failed', [
                'tenant_id' => $tenantId,
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            if (isset($previousTenantScope)) {
                config([
                    'tenant.company_id' => $previousTenantScope['company_id'],
                    'tenant.branch_id' => $previousTenantScope['branch_id'],
                    'tenant.fiscal_year_id' => $previousTenantScope['fiscal_year_id'],
                ]);
            }
            tenancy()->end();

            return response()->json([
                'success' => false,
                'message' => 'Failed to create company: '.$e->getMessage(),
            ], 500);
        }
    }

    public function updateStatus(Request $request, string $tenantId)
    {
        $validator = Validator::make($request->all(), [
            'is_active' => 'required|boolean',
            'reason' => 'nullable|string|max:1000',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $tenant = Tenant::findOrFail($tenantId);
        $before = ['is_active' => $tenant->is_active];
        $tenant->is_active = $request->boolean('is_active');
        $tenant->save();

        AuditLogger::logEvent('central', 'tenant_status_changed', null, null, $before, [
            'is_active' => $tenant->is_active,
            'reason' => $request->reason,
        ]);

        $status = $tenant->is_active ? 'activated' : 'suspended';

        return response()->json([
            'success' => true,
            'message' => "Tenant {$status}".($request->reason ? ": {$request->reason}" : ''),
            'data' => new TenantResource($tenant),
        ]);
    }

    /**
     * Search PAN on the IRD portal (driven by a headless-browser sidecar).
     */
    public function searchPan(SearchPanRequest $request)
    {
        $result = app(IrdPanService::class)->search($request->validated('pan'));

        return response()->json($result, $result['success'] ? 200 : 404);
    }

    /**
     * Drop the tenant-tier database if it exists (cleanup on failed creation).
     */
    private function dropTenantDatabase(string $tenantId): void
    {
        try {
            $dbName = config('tenancy.database.prefix', 'ibiz_').$tenantId.config('tenancy.database.suffix', '');

            $exists = DB::connection('central')->select(
                'SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?',
                [$dbName]
            );

            if (count($exists) > 0) {
                DB::connection('central')->statement("DROP DATABASE `{$dbName}`");
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to drop orphaned tenant database during cleanup', [
                'tenant_id' => $tenantId,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
