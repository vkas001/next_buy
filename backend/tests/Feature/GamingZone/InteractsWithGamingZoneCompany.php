<?php

declare(strict_types=1);

namespace Tests\Feature\GamingZone;

use App\Models\AppModule;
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
 * Bootstraps the gaming-zone module + a real sqlite company database for the
 * company-tier gaming-zone API tests (mirrors the hrm/appointments harnesses).
 *
 * The company database uses only the sqlite-compatible subset the module
 * needs: foundation, 01_company reference tables and the gaming-zone module
 * company migrations. The module's Spatie permissions are read from its
 * payloads/permissions.yaml and granted to the management user (gaming-zone
 * is not part of the core PermissionRegistry).
 */
trait InteractsWithGamingZoneCompany
{
    protected AppModule $gamingZoneModule;

    /**
     * Register + install the gaming-zone module for the test tenant and grant
     * its permissions to the management user.
     */
    protected function installGamingZoneModule(): void
    {
        $this->gamingZoneModule = AppModule::create([
            'key' => 'gaming-zone',
            'module_key' => 'gaming-zone',
            'display_name' => 'Gaming Zone',
            'component_name' => 'TenantGamingZone',
            'realms' => ['company'],
            'is_system' => false,
            'is_active' => true,
            'version' => '1.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
            'table_prefixes' => ['gz_'],
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->gamingZoneModule->id,
            'status' => 'enabled',
            'version' => '1.0.0',
            'installed_at' => now(),
        ]);

        $permissions = app(ModuleManifestParser::class)
            ->parsePermissions(base_path('packages/modules/gaming-zone'));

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
                base_path('packages/modules/accounting/database/migrations/company'),
                base_path('packages/modules/tax/database/migrations/company'),
                base_path('packages/modules/gaming-zone/database/migrations/company'),
            ],
            '--force' => true,
            '--realpath' => true,
        ]);

        $this->seedGamingChart();

        DB::purge('company');
    }

    /**
     * Seed the ledger bridges the gaming-zone vouchers resolve against: member
     * prepaid liability, service revenue, customer receivable and cash.
     */
    protected function seedGamingChart(): void
    {
        $company = DB::connection('company');

        foreach ([
            ['ADVANCE_FROM_CUSTOMERS', 'Advance from Customers'],
            ['SERVICE_SALES', 'Service Sales'],
            ['SUNDRY_DEBTORS', 'Sundry Debtors'],
            ['CASH', 'Cash Account'],
        ] as [$code, $alias]) {
            if ($company->table('company_accounts')->where('code', $code)->exists()) {
                continue;
            }

            $company->table('company_accounts')->insert([
                'account_id' => crc32($code),
                'code' => $code,
                'alias' => $alias,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Run a callback with an active company context (company connection +
     * config('tenant.company_id')).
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

    protected function cleanupCompanyDatabase(): void
    {
        DB::purge('company');
        config()->offsetUnset('database.connections.company');

        foreach (glob(database_path('ibiz_test_c*')) ?: [] as $file) {
            @unlink($file);
        }
    }
}
