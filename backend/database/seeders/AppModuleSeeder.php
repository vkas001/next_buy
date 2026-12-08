<?php

namespace Database\Seeders;

use App\Models\AppModule;
use App\Models\Tenant;
use App\Services\Modules\ModuleManifestParser;
use App\Services\Modules\ModuleRegistrar;
use App\Services\Tenancy\TenantProvisioningService;
use Illuminate\Database\Seeder;

/**
 * Seeds the **shell/system** app windows, then registers every module-owned
 * window from its `payloads/module.yaml` (`apps:`).
 *
 * Single source of truth (F1-C):
 *   - shell/system apps  → this seeder (`managed_by = seeder`);
 *   - module windows      → each module's manifest, via {@see ModuleRegistrar}
 *                           (`managed_by = module:<key>`).
 *
 * Module manifests are registered here so their rows exist before
 * `ModuleCategorySeeder` bundles them and before tenants/companies are
 * provisioned. `module:install` performs the same reconciliation later
 * (idempotently) alongside migrations/permissions.
 */
class AppModuleSeeder extends Seeder
{
    /**
     * Shell/system windows — apps NOT owned by a module. Public so the
     * `manifest:drift` check can reconcile against the same list.
     *
     * @var array<int, array<string, mixed>>
     */
    public const SYSTEM_APPS = [
        // ── OS workspace apps ──
        ['key' => 'financial-overview', 'display_name' => 'Financial Overview', 'component_name' => 'FinancialOverview', 'icon' => 'show_chart', 'realms' => ['company'], 'sort_order' => 1],
        ['key' => 'active-ledger', 'display_name' => 'Active Ledger', 'component_name' => 'ActiveLedger', 'icon' => 'receipt_long', 'realms' => ['company'], 'sort_order' => 2],
        ['key' => 'audit-vault', 'display_name' => 'Audit Vault & Readiness', 'component_name' => 'AuditVault', 'icon' => 'verified_user', 'realms' => ['company'], 'sort_order' => 3],
        ['key' => 'invoices', 'display_name' => 'Invoices & Document Library', 'component_name' => 'Invoices', 'icon' => 'folder', 'realms' => ['company'], 'sort_order' => 4],
        ['key' => 'tax-viewer', 'display_name' => 'Tax 2023.pdf', 'component_name' => 'TaxViewer', 'icon' => 'description', 'realms' => ['company'], 'sort_order' => 5],
        ['key' => 'settings', 'display_name' => 'OS Theme & Environment Settings', 'component_name' => 'Settings', 'icon' => 'settings', 'realms' => ['central', 'tenant', 'company'], 'sort_order' => 6],

        // ── Central platform apps ──
        ['key' => 'central-dashboard', 'display_name' => 'Central Dashboard', 'component_name' => 'CentralDashboard', 'icon' => 'layout-dashboard', 'realms' => ['central'], 'permission' => 'view analytics', 'sort_order' => 10],
        ['key' => 'tenants', 'display_name' => 'Tenants', 'component_name' => 'CentralTenants', 'icon' => 'building-2', 'realms' => ['central'], 'permission' => 'view tenants', 'sort_order' => 11],
        ['key' => 'packages', 'display_name' => 'Packages', 'component_name' => 'CentralPackages', 'icon' => 'package', 'realms' => ['central'], 'sort_order' => 12],
        ['key' => 'subscriptions', 'display_name' => 'Subscriptions', 'component_name' => 'CentralSubscriptions', 'icon' => 'repeat', 'realms' => ['central'], 'sort_order' => 13],
        ['key' => 'users', 'display_name' => 'Users', 'component_name' => 'CentralUsers', 'icon' => 'users', 'realms' => ['central'], 'permission' => 'central_users:view', 'sort_order' => 14],
        ['key' => 'layout-demo', 'display_name' => 'Layout Demos', 'component_name' => 'LayoutDemo', 'icon' => 'layout-template', 'realms' => ['central'], 'sort_order' => 15],

        // ── Central admin windows (previously missing from the manifest) ──
        ['key' => 'app-modules', 'display_name' => 'App Modules', 'component_name' => 'CentralAppModules', 'icon' => 'package', 'realms' => ['central'], 'sort_order' => 16],
        ['key' => 'audit-logs', 'display_name' => 'Audit Logs', 'component_name' => 'CentralAuditLogs', 'icon' => 'file-text', 'realms' => ['central'], 'sort_order' => 18],
        ['key' => 'integrations-catalog', 'display_name' => 'Integrations Catalogue', 'component_name' => 'CentralIntegrationsCatalog', 'icon' => 'layers', 'realms' => ['central'], 'sort_order' => 19],
        ['key' => 'company-types', 'display_name' => 'Company Types', 'component_name' => 'CentralCompanyTypes', 'icon' => 'tags', 'realms' => ['central'], 'sort_order' => 20],
    ];

    public function run(): void
    {
        $now = now();

        foreach (self::SYSTEM_APPS as $app) {
            AppModule::updateOrCreate(
                ['key' => $app['key']],
                [
                    'display_name' => $app['display_name'],
                    'component_name' => $app['component_name'],
                    'module_key' => null,
                    'icon' => $app['icon'] ?? null,
                    'realms' => $app['realms'] ?? null,
                    'permission' => $app['permission'] ?? null,
                    'is_system' => true,
                    'is_active' => true,
                    'managed_by' => 'seeder',
                    'version' => '1.0.0',
                    'sort_order' => $app['sort_order'] ?? 0,
                    'updated_at' => $now,
                ]
            );
        }

        // Register every module manifest: headless module row + its windows.
        $this->registerModuleManifests();

        // Deactivate (never delete) SEEDER-owned rows no longer declared here.
        // Rows owned by modules (`managed_by = module:<key>`) are left untouched.
        AppModule::query()
            ->where('managed_by', 'seeder')
            ->whereNotIn('key', array_column(self::SYSTEM_APPS, 'key'))
            ->update(['is_active' => false, 'updated_at' => $now]);

        $this->backfillInstallsForExistingTenants();
    }

    /**
     * Register all plugin module manifests found under `packages/modules/*`.
     */
    protected function registerModuleManifests(): void
    {
        $manifests = glob(base_path('packages/modules/*/payloads/module.yaml')) ?: [];
        if ($manifests === []) {
            return;
        }

        $parser = app(ModuleManifestParser::class);
        $registrar = app(ModuleRegistrar::class);

        foreach ($manifests as $path) {
            $basePath = dirname(dirname($path));
            $key = basename($basePath);

            try {
                $registrar->register($key, $parser->parse($basePath));
            } catch (\Throwable $e) {
                $this->command?->warn("Skipped module manifest [{$key}]: {$e->getMessage()}");
            }
        }
    }

    /**
     * Seed `installed_app_modules` rows for every existing tenant after the
     * manifest changes. Provisioning seeds these for new tenants; this makes a
     * standalone `db:seed --class=AppModuleSeeder` the backfill path for
     * already-provisioned tenants too (see .ai/rules/seeders.md).
     */
    protected function backfillInstallsForExistingTenants(): void
    {
        $tenantIds = Tenant::query()->pluck('id');

        if ($tenantIds->isEmpty()) {
            return;
        }

        $provisioning = app(TenantProvisioningService::class);

        foreach ($tenantIds as $tenantId) {
            $provisioning->installSystemModulesForTenant((string) $tenantId);
        }
    }
}
