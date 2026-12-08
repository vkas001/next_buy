<?php

declare(strict_types=1);

namespace Tests\Feature\Manufacturing;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use App\Services\Modules\ModuleManifestParser;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

/**
 * Bootstraps the manufacturing module + a real sqlite company database for the
 * company-tier manufacturing API tests (mirrors the appointments harness).
 *
 * The full company migration set uses MySQL-only DDL, so this provisions only
 * the sqlite-compatible subset the manufacturing tables need: foundation,
 * 01_company reference tables, masters (numbering) and the manufacturing
 * module.
 */
trait InteractsWithManufacturingCompany
{
    protected AppModule $manufacturingModule;

    protected function installManufacturingModule(): void
    {
        $this->manufacturingModule = AppModule::create([
            'key' => 'manufacturing',
            'module_key' => 'manufacturing',
            'display_name' => 'Manufacturing',
            'component_name' => 'TenantManufacturing',
            'realms' => ['company'],
            'is_system' => false,
            'is_active' => true,
            'bundle_url' => 'modules/manufacturing/1.0.0/bundle.js',
            'version' => '1.0.0',
            'min_kernel_version' => '2.0.0',
            'min_app_version' => '2.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
            'table_prefixes' => ['mfg_'],
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->manufacturingModule->id,
            'status' => 'enabled',
            'version' => '1.0.0',
            'installed_at' => now(),
        ]);

        $this->grantManufacturingPermissions();
    }

    /**
     * The manufacturing permissions are seeded on module install
     * (payloads/permissions.yaml). The shared PermissionRegistry does not list
     * a new vertical's permissions, so the test grants them explicitly.
     */
    protected function grantManufacturingPermissions(): void
    {
        $permissions = app(ModuleManifestParser::class)
            ->parsePermissions(base_path('packages/modules/manufacturing'));

        $this->withinTenant(function () use ($permissions): void {
            foreach ($permissions as $name) {
                Permission::firstOrCreate(['name' => $name, 'guard_name' => 'api']);
            }

            $this->managementUser->givePermissionTo($permissions);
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
        $dbPath = database_path('ibiz_test_c'.$companyId);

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

        $paths = [
            database_path('migrations/tenant/00_foundation'),
            database_path('migrations/tenant/01_company'),
            base_path('packages/modules/masters/database/migrations/company'),
            base_path('packages/modules/manufacturing/database/migrations/company'),
        ];

        Artisan::call('migrate', [
            '--database' => 'company',
            '--path' => $paths,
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
     * Run a callback with the company connection + config('tenant.company_id')
     * active, mirroring a live company request.
     */
    protected function withinCompany(callable $callback): mixed
    {
        return $this->withinTenant(function () use ($callback): mixed {
            config(['tenant.company_id' => $this->company->id]);

            return $callback();
        });
    }

    protected function cleanupCompanyDatabase(): void
    {
        DB::purge('company');
        config()->offsetUnset('database.connections.company');

        foreach (glob(database_path('ibiz_test_c*')) ?: [] as $file) {
            @unlink($file);
        }
    }
}
