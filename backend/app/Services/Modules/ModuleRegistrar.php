<?php

declare(strict_types=1);

namespace App\Services\Modules;

use App\Models\AppModule;

/**
 * Single source of truth for `app_modules` rows.
 *
 * A module manifest contributes:
 *   - one **headless module row** keyed by the module key — feature-gating
 *     metadata (`required_features`, `install_scope`, `version`, `realms`, …)
 *     with `component_name = NULL` (never a launcher window); and
 *   - zero or more **launcher window rows** declared under `apps`.
 *
 * Every row is tagged `managed_by = module:<key>` and reconciled idempotently,
 * so re-running `module:install` neither duplicates components nor clobbers
 * rows owned by the seeder, shell, or other modules.
 */
class ModuleRegistrar
{
    public const MANAGED_MODULE = 'module:';

    public const MANAGED_SEEDER = 'seeder';

    public const MANAGED_APP = 'app:';

    public const MANAGED_TYPE = 'type:';

    /**
     * Reconcile a module's rows from its manifest.
     *
     * @param  array<string, mixed>  $manifest
     */
    public function register(string $key, array $manifest): AppModule
    {
        $managedBy = self::MANAGED_MODULE.$key;

        // Headless gating row (no component → excluded from every launcher).
        $module = AppModule::query()->updateOrCreate(
            ['key' => $key],
            [
                'display_name' => $manifest['name'],
                'module_key' => null,
                'component_name' => null,
                'managed_by' => $managedBy,
                'icon' => $manifest['icon'] ?? null,
                'realms' => $manifest['realms'] ?? ['company'],
                'permission' => null,
                'is_system' => $manifest['is_system'] ?? false,
                'is_active' => true,
                'bundle_url' => $manifest['bundle_url'] ?? null,
                'integrity' => $manifest['integrity'] ?? null,
                'version' => $manifest['version'] ?? '1.0.0',
                'min_kernel_version' => $manifest['min_kernel_version'] ?? null,
                'min_app_version' => $manifest['min_app_version'] ?? null,
                'required_features' => $manifest['required_features'] ?? null,
                'requires' => $manifest['requires'] ?? null,
                'suggests' => $manifest['suggests'] ?? null,
                'install_scope' => $manifest['install_scope'] ?? 'company',
                'multi_instance' => $manifest['multi_instance'] ?? false,
                'table_prefixes' => $manifest['table_prefixes'] ?? null,
                // Headless rows never render; sort them last so any unfiltered
                // listing keeps real windows at the top.
                'sort_order' => 99999,
            ],
        );

        $declared = [];

        foreach ($manifest['apps'] ?? [] as $app) {
            $declared[] = $app['key'];

            AppModule::query()->updateOrCreate(
                ['key' => $app['key']],
                [
                    'display_name' => $app['display_name'],
                    'module_key' => $key,
                    'component_name' => $app['component_name'],
                    'managed_by' => $managedBy,
                    'icon' => $app['icon'] ?? $manifest['icon'] ?? null,
                    'realms' => $app['realms'] ?? $manifest['realms'] ?? ['company'],
                    'permission' => $app['permission'] ?? null,
                    // Launcher windows default to system (auto-installed per
                    // tenant), matching the legacy seeder behavior.
                    'is_system' => $app['is_system'] ?? true,
                    'is_active' => true,
                    'version' => $manifest['version'] ?? '1.0.0',
                    'sort_order' => $app['sort_order'] ?? 0,
                ],
            );
        }

        // Deactivate windows this module previously declared but no longer does
        // (never deletes — installed_app_modules references must survive).
        AppModule::query()
            ->where('managed_by', $managedBy)
            ->where('key', '!=', $key)
            ->whereNotIn('key', $declared)
            ->update(['is_active' => false, 'updated_at' => now()]);

        return $module;
    }

    /**
     * Reconcile a standalone/custom app or a per-company-type app (declared in
     * the architecture registry) into a launcher window row.
     *
     * @param  array<string, mixed>  $app
     */
    public function registerApp(array $app, string $source): AppModule
    {
        return AppModule::query()->updateOrCreate(
            ['key' => $app['id']],
            [
                'display_name' => $app['title'] ?? $app['id'],
                'module_key' => null,
                'component_name' => $app['componentName'] ?? null,
                'managed_by' => $source,
                'icon' => $app['icon'] ?? null,
                'realms' => $app['realms'] ?? (isset($app['realm']) ? [$app['realm']] : null),
                'permission' => $app['permission'] ?? null,
                'is_system' => false,
                'is_active' => true,
            ],
        );
    }
}
