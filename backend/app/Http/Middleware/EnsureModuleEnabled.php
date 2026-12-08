<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\AppModule;
use App\Models\Company;
use App\Models\InstalledAppModule;
use App\Models\Tenant;
use App\Models\TenantCompanyModule;
use App\Support\Modules\ModuleAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards module routes: the module must be enabled for the current tenant
 * (installed_app_modules.status = enabled), its required subscription features
 * must be present in the tenant's package, and — when a company context is
 * active — it must be enabled for the current company (tenant_company_modules),
 * unless no per-company row exists, in which case the tenant install governs.
 */
class EnsureModuleEnabled
{
    public function handle(Request $request, Closure $next, string $moduleKey): Response
    {
        $tenant = tenant();

        if (! $tenant) {
            abort(403, "Module '{$moduleKey}' requires a tenant context.");
        }

        $module = AppModule::query()->where('key', $moduleKey)->first();

        if (! $module) {
            abort(403, "Module '{$moduleKey}' not found.");
        }

        $enabled = InstalledAppModule::query()
            ->where('tenant_id', $tenant->id)
            ->where('status', 'enabled')
            ->where('app_module_id', $module->id)
            ->exists();

        if (! $enabled) {
            abort(403, "Module '{$moduleKey}' is not enabled for this tenant.");
        }

        // Billing gate: the tenant's package must include every required feature.
        // Dev install-all (config/modules.php) bypasses this — the same
        // --force-features semantics module:install used to put the install
        // row there in the first place. Install-row + per-company checks still
        // apply so an admin can still disable a module in dev.
        if (! (bool) config('modules.dev_install_all') || app()->isProduction()) {
            $missing = ModuleAccess::missingRequiredFeatures($tenant, $module);

            if (! empty($missing)) {
                abort(403, "Module '{$moduleKey}' requires subscription features: ".implode(', ', $missing).'.');
            }
        }

        // Per-company activation check: when a company context is active AND a
        // tenant_company_modules row exists for it, the row must be enabled.
        $companyId = config('tenant.company_id') ?? $request->attributes->get('tenant_company_id');

        if ($companyId) {
            $row = TenantCompanyModule::query()
                ->where('tenant_id', $tenant->id)
                ->where('company_id', $companyId)
                ->where('app_module_id', $module->id)
                ->first();

            if ($row && $row->status !== 'enabled') {
                abort(403, "Module '{$moduleKey}' is not enabled for this company.");
            }

            // Industry-category gate (S0): a restricted module is usable only
            // by a company whose category is in its allowed set. The gate only
            // constrains companies that have declared a category �?" a null
            // category is unrestricted (matching the manifest filter).
            $module->loadMissing('categoryAssignments');
            $category = Company::query()->whereKey($companyId)->value('category');

            if (! ModuleAccess::categoryAllowedFor($category, $module)) {
                abort(403, "Module '{$moduleKey}' is not available for this company's category.");
            }
        }

        return $next($request);
    }
}
