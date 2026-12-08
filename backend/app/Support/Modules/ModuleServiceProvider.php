<?php

declare(strict_types=1);

namespace App\Support\Modules;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Abstract base class that every module package extends.
 *
 * Handles migration path registration, permission seeding, route binding,
 * and the lifecycle hooks that `module:install` / `module:uninstall` call.
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    /** Module key (e.g. 'hrm'). Matches app_modules.key. */
    abstract public function key(): string;

    /** Read payloads/module.yaml → return parsed array. */
    abstract public function manifest(): array;

    /** Run seeders on the given connection (first-install only). */
    abstract public function seed(string $connection): void;

    /**
     * Boot the module: register migration paths, permissions, and routes.
     */
    public function boot(): void
    {
        // Migration paths must be registered on every boot, not only in console.
        // Company databases are provisioned through the HTTP API
        // (TenantController@provision → CompanyDatabaseManager::provision), so
        // the module company migration paths need to be available during web
        // requests too — otherwise module tables such as `tax_categories` are
        // never created and monolith migrations that reference them fail with a
        // "Failed to open the referenced table" foreign-key error.
        $this->registerMigrationPaths();

        $this->registerRoutes();
    }

    /**
     * Register the module's migration paths:
     *  - central/tenant dirs → tenancy.migration_parameters.--path (tenant DB provisioning)
     *  - company dir         → modules.company_migration_paths (consumed by
     *    CompanyDatabaseManager::companyMigrationPaths() for new company DBs)
     */
    protected function registerMigrationPaths(): void
    {
        $base = $this->moduleBasePath();

        $tenancyPaths = [];

        if (is_dir("{$base}/database/migrations/central")) {
            $tenancyPaths[] = (string) realpath("{$base}/database/migrations/central");
        }

        if (is_dir("{$base}/database/migrations/tenant")) {
            $tenancyPaths[] = (string) realpath("{$base}/database/migrations/tenant");
        }

        if ($tenancyPaths !== []) {
            $existing = (array) config('tenancy.migration_parameters.--path', []);
            config(['tenancy.migration_parameters.--path' => array_merge($existing, $tenancyPaths)]);
        }

        if (is_dir("{$base}/database/migrations/company")) {
            $companyPath = (string) realpath("{$base}/database/migrations/company");
            $existingCompany = (array) config('modules.company_migration_paths', []);

            config(['modules.company_migration_paths' => array_values(array_unique(array_merge($existingCompany, [$companyPath])))]);
        }
    }

    /**
     * Register module API routes under the tenant middleware stack.
     */
    protected function registerRoutes(): void
    {
        $key = $this->key();
        $routesFile = $this->moduleBasePath().'/routes/api.php';

        if (! is_file($routesFile)) {
            return;
        }

        // Same stack + R1 token binding + throttling as the first-party
        // company groups (routes/api/tenant.php) so module write surfaces
        // cannot be driven by a token bound to another tenant/company.
        Route::middleware([
            'throttle:tenant-api',
            'initialize.tenancy.by.header',
            'auth:api',
            'ensure.token.tenant.matches',
            'resolve.tenant.scope',
            'module.enabled:'.$key,
        ])
            ->prefix("api/company/{$key}")
            ->group($routesFile);
    }

    /** Path to this module's package directory (vendor or packages/modules). */
    abstract protected function moduleBasePath(): string;
}
