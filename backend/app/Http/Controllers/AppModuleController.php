<?php

namespace App\Http\Controllers;

use App\Http\Requests\InstallAppModuleRequest;
use App\Http\Requests\UninstallAppModuleRequest;
use App\Http\Resources\AppModuleResource;
use App\Models\AppModule;
use App\Models\Company;
use App\Models\Tenant;
use App\Models\TenantCompanyModule;
use App\Services\Api\QueryResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

class AppModuleController extends Controller
{
    public function __construct(
        protected QueryResolver $queryResolver
    ) {}

    /**
     * Display the app module registry. The central manager passes
     * `with_inactive=1` to see every module; callers default to active ones.
     */
    public function index(Request $request)
    {
        // Launcher windows only — headless module rows (component_name NULL)
        // are feature-gating metadata and must never appear as apps.
        $query = AppModule::query()->windows()->ordered();

        if (! $request->boolean('with_inactive')) {
            $query->active();
        }

        if ($realm = $request->query('realm')) {
            $query->whereJsonContains('realms', $realm);
        }

        if ($search = $this->queryResolver->searchTerm($request)) {
            $query->where(function ($q) use ($search) {
                $q->where('key', 'like', "%{$search}%")
                    ->orWhere('display_name', 'like', "%{$search}%")
                    ->orWhere('component_name', 'like', "%{$search}%");
            });
        }

        if ($this->queryResolver->wantsAllData($request)) {
            $modules = $query->get();
        } else {
            $modules = $query->paginate($request->integer('per_page', 20));
        }

        return AppModuleResource::collection($modules);
    }

    /**
     * Display the specified app module.
     */
    public function show(Request $request, AppModule $appModule)
    {
        return new AppModuleResource($appModule);
    }

    /**
     * Store a newly created app module.
     */
    public function store(StoreAppModuleRequest $request)
    {
        // Admin-authored rows are tagged `manual` so a later AppModuleSeeder run
        // (which reconciles `seeder`-owned rows) never deactivates them.
        $module = AppModule::create($request->validated() + ['managed_by' => 'manual']);

        return response()->json([
            'success' => true,
            'message' => 'App module created successfully',
            'data' => new AppModuleResource($module),
        ], 201);
    }

    /**
     * Update the specified app module.
     */
    public function update(UpdateAppModuleRequest $request, AppModule $appModule)
    {
        $appModule->update($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'App module updated successfully',
            'data' => new AppModuleResource($appModule),
        ]);
    }

    /**
     * Remove the specified app module.
     */
    public function destroy(AppModule $appModule)
    {
        if ($appModule->installs()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete an app module that has tenants installed on it.',
            ], 422);
        }

        $appModule->delete();

        return response()->json([
            'success' => true,
            'message' => 'App module deleted successfully',
        ]);
    }

    /**
     * Install a module for the given tenants (and optionally companies).
     * Central-admin only — routes are gated by the auth:api middleware.
     */
    public function install(InstallAppModuleRequest $request, AppModule $appModule)
    {
        $data = $request->validated();
        $tenantIds = $data['tenant_ids'] ?? [];
        $companyIds = $data['company_ids'] ?? [];

        $params = [
            'key' => $appModule->key,
        ];

        if (! empty($tenantIds)) {
            $params['--tenant'] = $tenantIds;
        }

        if (! empty($companyIds)) {
            $params['--companies'] = $companyIds;
        }

        if ($request->boolean('force_features')) {
            $params['--force-features'] = true;
        }

        $exitCode = Artisan::call('module:install', $params);
        $output = Artisan::output();

        $response = [
            'success' => $exitCode === 0,
            'message' => $exitCode === 0 ? 'Module installed successfully' : 'Module install encountered issues',
            'output' => $output,
            'module' => new AppModuleResource($appModule),
        ];

        return response()->json($response, $exitCode === 0 ? 200 : 422);
    }

    /**
     * Uninstall a module. Central-admin only.
     */
    public function uninstall(UninstallAppModuleRequest $request, AppModule $appModule)
    {
        $data = $request->validated();

        $params = ['key' => $appModule->key];

        if ($request->boolean('hard')) {
            $params['--hard'] = true;
        }

        if ($request->boolean('force')) {
            $params['--force'] = true;
        }

        $exitCode = Artisan::call('module:uninstall', $params);
        $output = Artisan::output();

        $response = [
            'success' => $exitCode === 0,
            'message' => $exitCode === 0 ? 'Module uninstalled successfully' : 'Module uninstall encountered issues',
            'output' => $output,
        ];

        return response()->json($response, $exitCode === 0 ? 200 : 422);
    }

    /**
     * The current tenant's app module manifest — the registry filtered to the
     * modules installed (or available to be installed) for this tenant.
     */
    public function manifest(Request $request)
    {
        $tenant = tenant();

        if (! $tenant) {
            return response()->json(['error' => 'Tenant not found'], 404);
        }

        $realm = $request->query('realm', 'tenant');
        $withInstalled = $request->boolean('with_installed');

        // Active company context (Phase 2.9): when a company is selected, a
        // module is visible only if its category allows it (or it is universal).
        $companyCategory = null;
        $companyActiveRows = null;
        if (($companyId = config('tenant.company_id'))) {
            $companyCategory = Company::query()
                ->whereKey($companyId)
                ->value('category');

            // Phase 5 per-company activation: read every per-company row for
            // the active company so the manifest can (a) expose the module's
            // `company_active` flag and (b) hide modules explicitly disabled
            // for this company from the StartMenu.
            $companyActiveRows = TenantCompanyModule::query()
                ->where('tenant_id', $tenant->id)
                ->where('company_id', $companyId)
                ->get()
                ->keyBy('app_module_id');
        }

        $modules = AppModule::query()
            ->active()
            ->ordered()
            ->when(in_array($realm, ['central', 'tenant', 'company'], true), function ($q) use ($realm) {
                $q->whereJsonContains('realms', $realm);
            })
            ->get()
            ->load('categoryAssignments')
            ->when($companyCategory !== null, function ($collection) use ($companyCategory) {
                return $collection->filter(function (AppModule $module) use ($companyCategory) {
                    $restricted = $module->restrictedCategoryKeys();

                    // Universal module (no restriction) — always visible.
                    if ($restricted === null) {
                        return true;
                    }

                    // Restricted module — visible only for the active category.
                    return in_array($companyCategory, $restricted, true);
                })->values();
            });

        if ($withInstalled) {
            $modules->load([
                'installs' => fn ($q) => $q->where('tenant_id', $tenant->id),
            ]);
        }

        // Phase 5: hide modules explicitly disabled for the active company and
        // annotate each module with its per-company activation flag. Modules
        // without a tenant_company_modules row default to the tenant install
        // state (matches EnsureModuleEnabled semantics).
        if ($companyActiveRows !== null) {
            $modules = $modules->filter(function (AppModule $module) use ($companyActiveRows) {
                $row = $companyActiveRows->get($module->id);

                if ($row && $row->status !== 'enabled') {
                    return false;
                }

                $module->companyActive = $row ? $row->status === 'enabled' : null;

                return true;
            })->values();
        }

        // Phase 5: only modules installed for the tenant appear in the tenant /
        // company workspace StartMenu. System modules are always installed at
        // provisioning time, so this keeps them while hiding not-yet-installed
        // optional packages.
        if ($withInstalled && in_array($realm, ['tenant', 'company'], true)) {
            $modules = $modules->filter(function (AppModule $module) {
                $install = $module->installs->first();

                return $install !== null && $install->status === 'enabled';
            })->values();
        }

        return response()->json([
            'success' => true,
            'tenant_id' => $tenant->id,
            'realm' => $realm,
            'modules' => AppModuleResource::collection($modules),
        ]);
    }

    /**
     * Per-company module activation status for a given tenant + company.
     * Returns all modules with their per-company enabled/disabled flag.
     */
    public function companyStatus(Request $request, string $tenantId, int $companyId)
    {
        $tenant = Tenant::findOrFail($tenantId);
        tenancy()->initialize($tenant);

        try {
            $modules = AppModule::query()
                ->active()
                ->windows()
                ->ordered()
                ->get()
                ->load(['installs' => fn ($q) => $q->where('tenant_id', $tenantId)]);

            $companyModuleRows = TenantCompanyModule::query()
                ->where('tenant_id', $tenantId)
                ->where('company_id', $companyId)
                ->get()
                ->keyBy('app_module_id');

            $result = $modules->map(function (AppModule $module) use ($companyModuleRows) {
                $installed = $module->installs->first();
                $companyModule = $companyModuleRows->get($module->id);

                return [
                    'id' => $module->id,
                    'key' => $module->key,
                    'display_name' => $module->display_name,
                    'is_installed' => $installed !== null && $installed->status === 'enabled',
                    'company_active' => $companyModule === null
                    ? app()->environment(['dev', 'local'])
                    : $companyModule->status === 'enabled',
                    'can_toggle' => $installed !== null,
                ];
            });

            tenancy()->end();

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Throwable $e) {
            tenancy()->end();

            return response()->json(['message' => $e->getMessage()], 500);
        }
    }

    /**
     * Toggle per-company module activation.
     */
    public function toggleCompany(Request $request, string $tenantId, int $companyId, AppModule $appModule)
    {
        $request->validate([
            'enabled' => ['required', 'boolean'],
        ]);

        $tenant = Tenant::findOrFail($tenantId);
        $enabled = $request->boolean('enabled');

        TenantCompanyModule::updateOrCreate(
            [
                'tenant_id' => $tenantId,
                'app_module_id' => $appModule->id,
                'company_id' => $companyId,
            ],
            ['status' => $enabled ? 'enabled' : 'disabled']
        );

        return response()->json([
            'success' => true,
            'message' => $enabled
                ? "Module [{$appModule->key}] enabled for company {$companyId}"
                : "Module [{$appModule->key}] disabled for company {$companyId}",
        ]);
    }

    /**
     * Tenant-side list of modules with per-company activation for the
     * current tenant's company settings UI.
     */
    public function companyModules(Request $request, int $companyId)
    {
        $tenant = tenant();

        if (! $tenant) {
            return response()->json(['error' => 'Tenant not found'], 404);
        }

        $modules = AppModule::query()
            ->active()
            ->ordered()
            ->get()
            ->load(['installs' => fn ($q) => $q->where('tenant_id', $tenant->id)]);

        $companyModuleRows = TenantCompanyModule::query()
            ->where('tenant_id', $tenant->id)
            ->where('company_id', $companyId)
            ->get()
            ->keyBy('app_module_id');

        $data = $modules->map(function (AppModule $module) use ($companyModuleRows) {
            $installed = $module->installs->first();
            $companyModule = $companyModuleRows->get($module->id);

            return [
                'id' => $module->id,
                'key' => $module->key,
                'module_key' => $module->module_key,
                'display_name' => $module->display_name,
                'is_installed' => $installed !== null && $installed->status === 'enabled',
                'company_active' => $companyModule === null
                    ? app()->environment(['dev', 'local'])
                    : $companyModule->status === 'enabled',
                'can_toggle' => $installed !== null,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Tenant-side per-company module toggle (company settings UI).
     */
    public function toggleCompanyModule(Request $request, int $companyId, AppModule $appModule)
    {
        $request->validate([
            'enabled' => ['required', 'boolean'],
        ]);

        $tenant = tenant();

        if (! $tenant) {
            return response()->json(['error' => 'Tenant not found'], 404);
        }

        TenantCompanyModule::updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'app_module_id' => $appModule->id,
                'company_id' => $companyId,
            ],
            ['status' => $request->boolean('enabled') ? 'enabled' : 'disabled']
        );

        return response()->json([
            'success' => true,
            'message' => $request->boolean('enabled')
                ? "Module [{$appModule->key}] enabled for company {$companyId}"
                : "Module [{$appModule->key}] disabled for company {$companyId}",
        ]);
    }
}
