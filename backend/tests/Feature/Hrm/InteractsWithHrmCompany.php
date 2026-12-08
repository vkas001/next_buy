<?php

declare(strict_types=1);

namespace Tests\Feature\Hrm;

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
use Spatie\Permission\PermissionRegistrar;

/**
 * Bootstraps the hrm module + a real sqlite company database for the
 * company-tier HRM tests (mirrors the website/integrations harnesses).
 *
 * The company database uses only the sqlite-compatible subset HRM needs:
 * foundation, 01_company reference tables and the HRM module company
 * migrations.
 */
trait InteractsWithHrmCompany
{
    protected AppModule $hrmModule;

    /**
     * Register + install the hrm module for the test tenant so both the
     * module.enabled:hrm gate and route registration pass.
     */
    protected function installHrmModule(): void
    {
        $this->hrmModule = AppModule::create([
            'key' => 'hrm',
            'module_key' => 'hrm',
            'display_name' => 'HRM',
            'component_name' => 'HrmMain',
            'realms' => ['company'],
            'is_system' => false,
            'is_active' => true,
            'version' => '1.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
            'table_prefixes' => ['hrm_'],
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->hrmModule->id,
            'status' => 'enabled',
            'version' => '1.0.0',
            'installed_at' => now(),
        ]);

        // Grant the module's canonical permission set (payloads/permissions.yaml)
        // to the management user. Newer HRM areas (cost centres, org chart,
        // analytics) are not in the shared PermissionRegistry, so the manifest
        // is the source of truth for them.
        $permissions = app(ModuleManifestParser::class)
            ->parsePermissions(base_path('packages/modules/hrm'));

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
        $dbPath = database_path('ibiz_hrmtest_c'.$companyId);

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
            ],
            '--force' => true,
            '--realpath' => true,
        ]);

        DB::purge('company');
    }

    /**
     * Create a second company, provision its company database and return it —
     * used by cross-company isolation tests.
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

    /**
     * Create a management user assigned to the test company with the given
     * role and return [plainToken, user].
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

    /**
     * Request builder for a custom token + company scope.
     */
    protected function withCompanyToken(string $token, ?Company $company = null): static
    {
        return $this->withHeader('X-Tenant-ID', $this->tenant->id)
            ->withHeader('X-Company-ID', (string) ($company ?? $this->company)->id)
            ->withToken($token);
    }

    protected function cleanupCompanyDatabase(): void
    {
        DB::purge('company');
        config()->offsetUnset('database.connections.company');

        foreach (glob(database_path('ibiz_hrmtest_c*')) ?: [] as $file) {
            @unlink($file);
        }
    }
}
