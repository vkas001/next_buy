<?php

namespace App\Http\Controllers\Tenant\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCompanyRequest;
use App\Http\Requests\UpdateCompanyRequest;
use App\Http\Resources\BranchResource;
use App\Http\Resources\CompanyAccountResource;
use App\Http\Resources\CompanyResource;
use App\Models\CentralCompanyDomain;
use App\Models\Company;
use App\Models\Tenant\CompanyCategory;
use App\Services\Tenancy\CompanyDatabaseManager;
use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class CompanyController extends Controller
{
    public function __construct(
        protected CompanyDatabaseManager $companyDatabaseManager
    ) {}

    /**
     * List all companies for the current tenant.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Company::query();

        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%");
            });
        }

        if ($request->has('active')) {
            $query->where('is_active', $request->boolean('active'));
        }

        $companies = $query->with('companyCategory')->orderBy('name')->get();

        return CompanyResource::collection($companies);
    }

    /**
     * Store a new company.
     */
    public function store(StoreCompanyRequest $request): JsonResponse
    {
        $tenant = tenancy()->tenant;

        if (! $tenant->canAddCompany()) {
            return response()->json([
                'success' => false,
                'message' => 'Company limit reached. Your package allows '.$tenant->max_companies.' companies.',
            ], 403);
        }

        try {
            $company = Company::create($request->validated());

            // Provision the company's own database (per-company tier).
            $this->companyDatabaseManager->provision((int) $company->id, $tenant->id, $company->name);

            // Set company context so CompanyScoped models resolve to the company connection.
            $previousCompanyId = config('tenant.company_id');
            config(['tenant.company_id' => $company->id]);

            // Create branch if provided
            $branch = null;
            if ($request->filled('branch')) {
                $branchData = $request->input('branch');
                $branchData['company_id'] = $company->id;
                $branchData['is_main'] = $branchData['is_main'] ?? true;
                $branchData['is_active'] = $branchData['is_active'] ?? true;
                $branch = Branch::create($branchData);
            }

            // Restore previous company context.
            config(['tenant.company_id' => $previousCompanyId]);

            return response()->json([
                'success' => true,
                'message' => 'Company created and database provisioned successfully',
                'data' => new CompanyResource($company),
                'branch' => $branch ? new BranchResource($branch) : null,
            ], 201);
        } catch (\Throwable $e) {
            Log::error('Failed to create company', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create company: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Active company categories available to this tenant, for the
     * company-type selector on the create/edit forms.
     */
    public function categories(): JsonResponse
    {
        $categories = CompanyCategory::query()
            ->where('is_active', true)
            ->orderBy('display_name')
            ->get(['key', 'display_name', 'description'])
            ->map(fn (CompanyCategory $c): array => [
                'key' => $c->key,
                'display_name' => $c->display_name,
                'description' => $c->description,
            ]);

        return response()->json([
            'success' => true,
            'data' => $categories,
        ]);
    }

    /**
     * Show a specific company.
     */
    public function show(string $id): CompanyResource
    {
        $company = Company::with('companyCategory')->findOrFail($id);

        return new CompanyResource($company);
    }

    /**
     * Update a company.
     */
    public function update(UpdateCompanyRequest $request, string $id): JsonResponse
    {
        $company = Company::findOrFail($id);

        try {
            $company->update($request->validated());

            return response()->json([
                'success' => true,
                'message' => 'Company updated successfully',
                'data' => new CompanyResource($company),
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to update company', [
                'company_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update company: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Delete a company.
     */
    public function destroy(string $id): JsonResponse
    {
        $company = Company::findOrFail($id);

        try {
            $company->delete();

            return response()->json([
                'success' => true,
                'message' => 'Company deleted successfully',
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to delete company', [
                'company_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete company: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get the setup checklist for a company.
     */
    public function checklist(string $id): JsonResponse
    {
        $company = Company::findOrFail($id);
        $tracking = $company->tracking ?? [];
        $checklist = $tracking['setup_checklist'] ?? [];

        return response()->json([
            'success' => true,
            'data' => $checklist,
        ]);
    }

    /**
     * Update a checklist item for a company.
     */
    public function updateChecklist(Request $request, string $id): JsonResponse
    {
        $company = Company::findOrFail($id);

        $validated = $request->validate([
            'key' => 'required|string',
            'status' => 'required|in:pending,in_progress,complete',
            'section' => 'nullable|string',
            'is_required' => 'boolean',
            'metadata' => 'nullable|array',
        ]);

        try {
            $tracking = $company->tracking ?? [];
            $checklist = $tracking['setup_checklist'] ?? [];

            $checklist[$validated['key']] = [
                'status' => $validated['status'],
                'section' => $validated['section'] ?? $checklist[$validated['key']]['section'] ?? 'general',
                'is_required' => $validated['is_required'] ?? $checklist[$validated['key']]['is_required'] ?? true,
                'metadata' => array_merge($checklist[$validated['key']]['metadata'] ?? [], $validated['metadata'] ?? []),
                'updated_at' => now()->toISOString(),
            ];

            $tracking['setup_checklist'] = $checklist;
            $company->update(['tracking' => $tracking]);

            return response()->json([
                'success' => true,
                'message' => 'Checklist updated',
                'data' => $checklist[$validated['key']],
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to update checklist', [
                'company_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update checklist: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Bulk update checklist items for a company.
     */
    public function bulkUpdateChecklist(Request $request, string $id): JsonResponse
    {
        $company = Company::findOrFail($id);

        $validated = $request->validate([
            'items' => 'required|array',
            'items.*.key' => 'required|string',
            'items.*.status' => 'required|in:pending,in_progress,complete',
            'items.*.section' => 'nullable|string',
            'items.*.is_required' => 'boolean',
            'items.*.metadata' => 'nullable|array',
        ]);

        try {
            $tracking = $company->tracking ?? [];
            $checklist = $tracking['setup_checklist'] ?? [];

            foreach ($validated['items'] as $item) {
                $checklist[$item['key']] = [
                    'status' => $item['status'],
                    'section' => $item['section'] ?? $checklist[$item['key']]['section'] ?? 'general',
                    'is_required' => $item['is_required'] ?? $checklist[$item['key']]['is_required'] ?? true,
                    'metadata' => array_merge($checklist[$item['key']]['metadata'] ?? [], $item['metadata'] ?? []),
                    'updated_at' => now()->toISOString(),
                ];
            }

            $tracking['setup_checklist'] = $checklist;
            $company->update(['tracking' => $tracking]);

            return response()->json([
                'success' => true,
                'message' => 'Checklist bulk updated',
                'data' => $checklist,
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to bulk update checklist', [
                'company_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to bulk update checklist: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Check if the company database exists.
     */
    public function checkDatabase(string $id): JsonResponse
    {
        $tenant = tenancy()->tenant;
        $exists = $this->companyDatabaseManager->exists((int) $id, $tenant->id);

        return response()->json([
            'success' => true,
            'exists' => $exists,
        ]);
    }

    /**
     * Provision the company database (create, migrate, seed).
     */
    public function provisionDatabase(string $id): JsonResponse
    {
        $tenant = tenancy()->tenant;
        $company = Company::findOrFail($id);

        try {
            $this->companyDatabaseManager->provision((int) $company->id, $tenant->id, $company->name);

            return response()->json([
                'success' => true,
                'message' => 'Company database provisioned successfully',
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to provision company database', [
                'company_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to provision database: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Per-company setup summary â€” the tenant-side mirror of the central
     * TenantController::setupSummary row for a single company. Counts
     * operational tables inside the company database (when provisioned).
     */
    public function summary(Request $request, string $id): JsonResponse
    {
        $tenant = tenancy()->tenant;
        $company = Company::findOrFail($id);

        $result = [
            'company_id' => $company->id,
            'name' => $company->name,
            'is_active' => (bool) $company->is_active,
            'database' => ['exists' => false],
            'can_manage_users' => (bool) $request->user()?->hasPermissionTo('users:view'),
            'branches_count' => 0,
            'fiscal_years_count' => 0,
            'current_fiscal_year' => null,
            'accounts_count' => 0,
            'items_count' => 0,
            'document_templates_count' => 0,
            'sale_types_count' => 0,
            'voucher_types_count' => 0,
            'document_number_sequences_count' => 0,
            'users_count' => 0,
            'tax_setting_configured' => false,
            'currency_setting_configured' => false,
        ];

        try {
            if (! $this->companyDatabaseManager->exists((int) $company->id, $tenant->id)) {
                return response()->json(['success' => true, 'data' => $result]);
            }

            $this->companyDatabaseManager->setCompanyConnection((int) $company->id, $tenant->id);
            $result['database'] = ['exists' => true];

            $conn = DB::connection('company');
            $schema = Schema::connection('company');

            $result['branches_count'] = $schema->hasTable('branches') ? $conn->table('branches')->count() : 0;

            if ($schema->hasTable('fiscal_years')) {
                $fy = $conn->table('fiscal_years');
                $result['fiscal_years_count'] = (clone $fy)->count();
                $result['current_fiscal_year'] = (clone $fy)->where('is_current', true)->value('name');
            }

            foreach ([
                'accounts_count' => 'company_accounts',
                'items_count' => 'items',
                'document_templates_count' => 'document_templates',
                'sale_types_count' => 'sales_document_types',
                'voucher_types_count' => 'voucher_types',
                'document_number_sequences_count' => 'document_number_sequences',
                'users_count' => 'users',
            ] as $key => $table) {
                $result[$key] = $schema->hasTable($table) ? $conn->table($table)->count() : 0;
            }

            $result['tax_setting_configured'] = $schema->hasTable('tax_settings') && $conn->table('tax_settings')->exists();
            $result['currency_setting_configured'] = $schema->hasTable('company_currency_settings') && $conn->table('company_currency_settings')->exists();
        } catch (\Throwable $e) {
            Log::warning('Failed to load company setup summary', [
                'company_id' => $id,
                'error' => $e->getMessage(),
            ]);

            $result['database'] = ['exists' => false];
        }

        return response()->json(['success' => true, 'data' => $result]);
    }

    /**
     * Per-company chart of accounts â€” the `company_accounts` association rows
     * that live inside the company database, each bridged to the tenant-shared
     * `accounts` ledger. Returns an empty list (never a 500) when the company
     * database is missing or only partially provisioned.
     */
    public function accounts(string $id): JsonResponse
    {
        $tenant = tenancy()->tenant;
        $company = Company::findOrFail($id);

        $result = [
            'company_id' => (int) $company->id,
            'database' => ['exists' => false],
            'accounts' => [],
        ];

        try {
            if (! $this->companyDatabaseManager->exists((int) $company->id, $tenant->id)) {
                return response()->json(['success' => true, 'data' => $result]);
            }

            $this->companyDatabaseManager->setCompanyConnection((int) $company->id, $tenant->id);
            config(['tenant.company_id' => $company->id]);
            $result['database'] = ['exists' => true];

            $accounts = CompanyAccount::query()
                ->with(['account.accountGroup', 'balances'])
                ->orderBy('code')
                ->orderBy('id')
                ->get();

            $result['accounts'] = CompanyAccountResource::collection($accounts)->resolve();
        } catch (\Throwable $e) {
            Log::warning('Failed to load company accounts', [
                'company_id' => $id,
                'error' => $e->getMessage(),
            ]);

            $result['database'] = ['exists' => false];
            $result['accounts'] = [];
        }

        return response()->json(['success' => true, 'data' => $result]);
    }

    /**
     * Domains linked to a company (central `company_domains`, scoped to the
     * current tenant â€” the source of truth for host resolution).
     */
    public function domains(string $id): JsonResponse
    {
        $tenant = tenancy()->tenant;

        $domains = CentralCompanyDomain::query()
            ->where('tenant_id', $tenant->id)
            ->where('company_id', $id)
            ->orderByDesc('domain')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $domains,
        ]);
    }

    /**
     * Link a domain to a company (writes the central table with the same
     * exclusivity + ownership rules as the central admin surface).
     */
    public function addDomain(Request $request, string $id): JsonResponse
    {
        $tenant = tenancy()->tenant;
        Company::findOrFail($id);

        $validated = $request->validate([
            'domain' => ['required', 'string', 'max:255'],
        ]);

        $domain = strtolower((string) preg_replace('#^https?://#', '', trim($validated['domain'])));

        if ($domain === '') {
            return response()->json([
                'success' => false,
                'message' => 'A valid domain is required.',
            ], 422);
        }

        if (CentralCompanyDomain::query()->where('domain', $domain)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'This domain is already linked to a company.',
            ], 422);
        }

        $takenByTenant = DB::connection(config('tenancy.database.central_connection'))
            ->table('domains')->where('domain', $domain)->exists();
        if ($takenByTenant) {
            return response()->json([
                'success' => false,
                'message' => 'This domain is already bound to a tenant.',
            ], 422);
        }

        try {
            $record = CentralCompanyDomain::create([
                'tenant_id' => $tenant->id,
                'company_id' => $id,
                'domain' => $domain,
            ]);

            cache()->forget('host_resolution:'.$domain);

            return response()->json([
                'success' => true,
                'message' => 'Domain linked to company',
                'data' => $record,
            ], 201);
        } catch (\Throwable $e) {
            Log::error('Failed to link company domain', [
                'tenant_id' => $tenant->id,
                'company_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to link domain: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Unlink a domain from a company.
     */
    public function removeDomain(string $id, int $domainId): JsonResponse
    {
        $tenant = tenancy()->tenant;

        $domain = CentralCompanyDomain::query()
            ->where('tenant_id', $tenant->id)
            ->where('company_id', $id)
            ->find($domainId);

        if (! $domain) {
            return response()->json([
                'success' => false,
                'message' => 'Domain not found for this company.',
            ], 404);
        }

        $host = $domain->domain;

        try {
            $domain->delete();
            cache()->forget('host_resolution:'.$host);

            return response()->json([
                'success' => true,
                'message' => 'Domain removed from company',
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to remove company domain', [
                'tenant_id' => $tenant->id,
                'company_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to remove domain: '.$e->getMessage(),
            ], 500);
        }
    }
}
