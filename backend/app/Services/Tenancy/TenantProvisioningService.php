<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use App\Models\ModuleCategory;

/**
 * Tenant/company provisioning hooks that seed module install rows.
 *
 * System modules (`app_modules.is_system = true`) are always available to every
 * tenant: an `installed_app_modules` row (status: enabled) is created for each
 * new tenant at provisioning time. This service centralises that seeding so the
 * manifest can expose bundled modules from the moment a tenant or company exists.
 *
 * Development convenience (config/modules.php → dev_install_all, env
 * MODULES_DEV_INSTALL_ALL=true): when enabled — never in production — install
 * rows are seeded for EVERY active app_modules row, so optional/paid modules
 * are available for all tenants and companies by default in dev.
 */
class TenantProvisioningService
{
    /**
     * Seed `installed_app_modules` rows for every active system module of a
     * tenant. Idempotent — existing rows are left untouched (or re-enabled
     * if a previous install had disabled them).
     *
     * @return int number of rows newly created
     */
    public function installSystemModulesForTenant(string $tenantId): int
    {
        $modules = AppModule::query()
            ->where('is_system', true)
            ->where('is_active', true)
            ->get();

        if ($this->devInstallAll()) {
            // Dev convenience: union of system + optional modules, so optional
            // ones appear in the StartMenu without per-tenant module:install.
            $modules = $modules->merge(
                AppModule::query()
                    ->where('is_system', false)
                    ->where('is_active', true)
                    ->get()
            )->unique('id');
        }

        return $this->seedInstallRows($tenantId, $modules);
    }

    /**
     * Seed system-module install rows for a newly provisioned company.
     *
     * System modules are installed at tenant granularity — the company hook only
     * guarantees the tenant rows exist (idempotent) so a company provisioned
     * directly (e.g. via centralAddCompany on an existing tenant) still gets its
     * bundled modules. Per-company activation pivoting is introduced with the
     * `tenant_company_modules` table (Phase 3).
     */
    public function installSystemModulesForCompany(string $tenantId, int $companyId): int
    {
        return $this->installSystemModulesForTenant($tenantId);
    }

    /**
     * Install the tenant rows for a company category's default modules
     * (`module_categories.default_in_category = true`). Idempotent.
     *
     * Per-company activation is intentionally NOT written: the absence of a
     * `tenant_company_modules` row already means "enabled" and admins only write
     * rows to disable a module for a company. A null category installs nothing.
     *
     * @return int number of rows newly created
     */
    public function installCategoryDefaultsForCompany(string $tenantId, int $companyId, ?string $category): int
    {
        if ($category === null || $category === '') {
            return 0;
        }

        $appModuleIds = ModuleCategory::query()
            ->where('category_key', $category)
            ->where('default_in_category', true)
            ->pluck('app_module_id');

        if ($appModuleIds->isEmpty()) {
            return 0;
        }

        $modules = AppModule::query()
            ->whereIn('id', $appModuleIds)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        return $this->seedInstallRows($tenantId, $modules);
    }

    /**
     * Whether dev auto-install is on: the flag must be enabled AND the app
     * must not be running in production.
     */
    protected function devInstallAll(): bool
    {
        return (bool) config('modules.dev_install_all') && ! app()->isProduction();
    }

    /**
     * Idempotently seed enabled install rows for the given modules on a tenant.
     *
     * @param  iterable<int, AppModule>  $modules
     */
    protected function seedInstallRows(string $tenantId, iterable $modules): int
    {
        $created = 0;

        foreach ($modules as $module) {
            $row = InstalledAppModule::query()
                ->where('tenant_id', $tenantId)
                ->where('app_module_id', $module->id)
                ->first();

            if ($row === null) {
                InstalledAppModule::create([
                    'tenant_id' => $tenantId,
                    'app_module_id' => $module->id,
                    'status' => 'enabled',
                    'version' => $module->version,
                    'installed_at' => now(),
                ]);
                $created++;

                continue;
            }

            if ($row->status !== 'enabled' || $row->version !== $module->version) {
                $row->update([
                    'status' => 'enabled',
                    'version' => $module->version,
                ]);
            }
        }

        return $created;
    }
}
