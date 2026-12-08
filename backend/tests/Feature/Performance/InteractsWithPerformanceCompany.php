<?php

declare(strict_types=1);

namespace Tests\Feature\Performance;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use App\Services\Modules\ModuleManifestParser;
use App\Services\Tenancy\CompanyContextResolver;
use Closure;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Bootstraps the performance module + a real sqlite company database for the
 * company-tier PMS tests.
 *
 * The company database uses only the sqlite-compatible subset the module
 * needs: foundation, 01_company reference tables, the HRM module (performance
 * declares `requires: [hrm]` and soft-references `hrm_employees`) and the
 * performance module company migrations. Permissions come from
 * payloads/permissions.yaml (performance is not in the core PermissionRegistry).
 */
trait InteractsWithPerformanceCompany
{
    protected AppModule $performanceModule;

    protected function installPerformanceModule(): void
    {
        $this->performanceModule = AppModule::create([
            'key' => 'performance',
            'module_key' => 'performance',
            'display_name' => 'Performance',
            'component_name' => 'TenantPerformance',
            'realms' => ['company'],
            'is_system' => false,
            'is_active' => true,
            'version' => '1.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
            'requires' => ['hrm'],
            'table_prefixes' => ['perf_'],
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->performanceModule->id,
            'status' => 'enabled',
            'version' => '1.0.0',
            'installed_at' => now(),
        ]);

        $permissions = app(ModuleManifestParser::class)
            ->parsePermissions(base_path('packages/modules/performance'));

        $this->withinTenant(function () use ($permissions): void {
            foreach ($permissions as $permission) {
                Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'api']);
            }

            $this->managementUser->givePermissionTo($permissions);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });
    }

    protected function assignManagementUserToCompany(): void
    {
        $this->withinTenant(function (): void {
            $this->managementUser->companyAssignments()->create([
                'company_id' => $this->company->id,
                'role_id' => $this->managerRole->id,
            ]);
        });
    }

    /**
     * Create + migrate the sqlite company database for the given company.
     */
    protected function provisionCompanyDatabase(int $companyId): void
    {
        $dbPath = database_path('ibiz_perftest_c'.$companyId);

        if (! is_file($dbPath)) {
            touch($dbPath);
        }

        config([
            'database.connections.company' => [
                'driver' => 'sqlite',
                'database' => $dbPath,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);

        DB::purge('company');

        Artisan::call('migrate', [
            '--database' => 'company',
            '--path' => [
                database_path('migrations/tenant/00_foundation'),
                database_path('migrations/tenant/01_company'),
                base_path('packages/modules/hrm/database/migrations/company'),
                base_path('packages/modules/performance/database/migrations/company'),
            ],
            '--force' => true,
            '--realpath' => true,
        ]);

        DB::purge('company');
    }

    /**
     * Run a callback with an active company context (company connection +
     * config('tenant.company_id')) so CompanyScoped models read/write the
     * right company database outside an HTTP request.
     */
    protected function onCompany(int $companyId, Closure $callback): mixed
    {
        return $this->withinTenant(function () use ($companyId, $callback): mixed {
            app(CompanyContextResolver::class)->resolve($companyId);

            try {
                return $callback();
            } finally {
                app(CompanyContextResolver::class)->clear();
            }
        });
    }

    protected function authCompany(): static
    {
        return $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->company->id);
    }

    protected function cleanupCompanyDatabase(): void
    {
        DB::purge('company');
        config()->offsetUnset('database.connections.company');

        foreach (glob(database_path('ibiz_perftest_c*')) ?: [] as $file) {
            @unlink($file);
        }
    }
}
