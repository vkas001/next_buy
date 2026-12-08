<?php

declare(strict_types=1);

namespace Tests\Feature\Hospital;

use App\Models\AppModule;
use App\Models\Company;
use App\Models\InstalledAppModule;
use App\Models\User;
use App\Services\Modules\ModuleManifestParser;
use App\Services\Tenancy\CompanyContextResolver;
use Closure;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Bootstraps the hospital module + a real sqlite company database for the
 * company-tier hospital API tests (mirrors the hrm/appointments harnesses).
 *
 * The full company migration set uses MySQL-only DDL, so this provisions only
 * the sqlite-compatible subset the hospital tables need: foundation,
 * 01_company reference tables and the hospital module.
 */
trait InteractsWithHospitalCompany
{
    protected AppModule $hospitalModule;

    /**
     * Register + install the hospital module for the test tenant so both the
     * module.enabled:hospital gate and route registration pass.
     */
    protected function installHospitalModule(): void
    {
        $this->hospitalModule = AppModule::create([
            'key' => 'hospital',
            'module_key' => 'hospital',
            'display_name' => 'Hospital',
            'component_name' => 'TenantHospital',
            'realms' => ['company'],
            'is_system' => false,
            'is_active' => true,
            'version' => '1.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
            'table_prefixes' => ['hosp_'],
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->hospitalModule->id,
            'status' => 'enabled',
            'version' => '1.0.0',
            'installed_at' => now(),
        ]);
    }

    /**
     * Bind the management user to the test company and grant the hospital
     * module's permissions (they are not part of the base PermissionRegistry).
     */
    protected function assignManagementUserToCompany(): void
    {
        $this->withinTenant(function (): void {
            $this->managementUser->companyAssignments()->create([
                'company_id' => $this->company->id,
                'role_id' => $this->managerRole->id,
            ]);

            $permissions = app(ModuleManifestParser::class)
                ->parsePermissions(base_path('packages/modules/hospital'));

            foreach ($permissions as $name) {
                Permission::firstOrCreate(['name' => $name, 'guard_name' => 'api']);
            }

            $this->managementUser->givePermissionTo($permissions);
        });
    }

    /**
     * Create + migrate the sqlite company database for the given company.
     */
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

        Artisan::call('migrate', [
            '--database' => 'company',
            '--path' => [
                database_path('migrations/tenant/00_foundation'),
                database_path('migrations/tenant/01_company'),
                base_path('packages/modules/masters/database/migrations/company'),
                base_path('packages/modules/hospital/database/migrations/company'),
            ],
            '--force' => true,
            '--realpath' => true,
        ]);

        DB::purge('company');
    }

    /**
     * Run a callback with an active company context so CompanyScoped models
     * read/write the right company database outside an HTTP request.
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

    /**
     * Create a second company, provision its company database and return it.
     */
    protected function provisionSecondCompany(string $name = 'Second Company'): Company
    {
        $company = $this->withinTenant(fn (): Company => Company::create([
            'name' => $name,
            'date_type' => 'AD',
        ]));

        $this->provisionCompanyDatabase((int) $company->id);

        return $company;
    }

    /**
     * Create a company user assigned to the test company with the given role
     * and return [plainToken, user].
     *
     * @return array{0: string, 1: User}
     */
    protected function createUserWithRole(Role $role, string $username): array
    {
        return $this->withinTenant(function () use ($role, $username): array {
            $user = User::factory()->create([
                'name' => $username,
                'username' => $username,
                'email' => $username.'@example.test',
                'is_active' => true,
            ]);

            $user->companyAssignments()->create([
                'company_id' => $this->company->id,
                'role_id' => $role->id,
            ]);

            $token = $user->createToken('auth_token');
            $token->token->forceFill(['tenant_id' => $this->tenant->id])->save();

            return [$token->accessToken, $user];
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
