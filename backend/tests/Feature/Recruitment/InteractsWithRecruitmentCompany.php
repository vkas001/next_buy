<?php

namespace Tests\Feature\Recruitment;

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
 * Bootstraps the recruitment module + a real sqlite company database for the
 * company-tier ATS tests.
 *
 * The company database uses only the sqlite-compatible subset the module
 * needs: foundation, 01_company reference tables, the HRM module (recruitment
 * declares `requires: [hrm]` and soft-references `hrm_employees`) and the
 * recruitment module company migrations. Permissions come from
 * payloads/permissions.yaml (recruitment is not in the core PermissionRegistry).
 */
trait InteractsWithRecruitmentCompany
{
    protected AppModule $recruitmentModule;

    protected function installRecruitmentModule(): void
    {
        $this->recruitmentModule = AppModule::create([
            'key' => 'recruitment',
            'module_key' => 'recruitment',
            'display_name' => 'Recruitment',
            'component_name' => 'TenantRecruitment',
            'realms' => ['company'],
            'is_system' => false,
            'is_active' => true,
            'version' => '1.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
            'requires' => ['hrm'],
            'table_prefixes' => ['rec_'],
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->recruitmentModule->id,
            'status' => 'enabled',
            'version' => '1.0.0',
            'installed_at' => now(),
        ]);

        $permissions = app(ModuleManifestParser::class)
            ->parsePermissions(base_path('packages/modules/recruitment'));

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
        $dbPath = database_path('ibiz_rectest_c'.$companyId);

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
                base_path('packages/modules/recruitment/database/migrations/company'),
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

        foreach (glob(database_path('ibiz_rectest_c*')) ?: [] as $file) {
            @unlink($file);
        }
    }
}
