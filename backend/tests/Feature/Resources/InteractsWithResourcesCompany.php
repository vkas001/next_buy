<?php

declare(strict_types=1);

namespace Tests\Feature\Resources;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use App\Services\Modules\ModuleManifestParser;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Bootstraps the resources module + a real sqlite company database for the
 * company-tier resources API tests.
 *
 * The company database uses only the sqlite-compatible subset the module needs:
 * foundation, 01_company reference tables and the resources company migrations.
 * The module's Spatie permissions are read from payloads/permissions.yaml and
 * granted to the management user (resources is not part of the core
 * PermissionRegistry).
 */
trait InteractsWithResourcesCompany
{
    protected AppModule $resourcesModule;

    protected function installResourcesModule(): void
    {
        $this->resourcesModule = AppModule::create([
            'key' => 'resources',
            'module_key' => 'resources',
            'display_name' => 'Resources',
            'component_name' => 'TenantResources',
            'realms' => ['company'],
            'is_system' => false,
            'is_active' => true,
            'version' => '1.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
            'table_prefixes' => ['resource_'],
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->resourcesModule->id,
            'status' => 'enabled',
            'version' => '1.0.0',
            'installed_at' => now(),
        ]);

        $permissions = app(ModuleManifestParser::class)
            ->parsePermissions(base_path('packages/modules/resources'));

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

    protected function provisionCompanyDatabase(int $companyId): void
    {
        $dbPath = database_path('ibiz_restest_c'.$companyId);

        DB::purge('company');

        if (is_file($dbPath)) {
            @unlink($dbPath);
        }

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

        Artisan::call('migrate:fresh', [
            '--database' => 'company',
            '--path' => [
                database_path('migrations/tenant/00_foundation'),
                database_path('migrations/tenant/01_company'),
                base_path('packages/modules/resources/database/migrations/company'),
            ],
            '--force' => true,
            '--realpath' => true,
        ]);

        DB::purge('company');
    }

    protected function authCompany(): static
    {
        return $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->company->id);
    }

    /**
     * Run a callback with tenancy + the active company so CompanyScoped models
     * (and direct service calls) resolve to the `company` connection.
     */
    protected function withinCompanyContext(callable $callback): mixed
    {
        tenancy()->initialize($this->tenant);
        config(['tenant.company_id' => $this->company->id]);

        try {
            return $callback();
        } finally {
            config(['tenant.company_id' => null]);
            tenancy()->end();
        }
    }

    protected function cleanupCompanyDatabase(): void
    {
        DB::purge('company');
        config()->offsetUnset('database.connections.company');

        foreach (glob(database_path('ibiz_restest_c*')) ?: [] as $file) {
            @unlink($file);
        }
    }
}
