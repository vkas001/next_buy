<?php

declare(strict_types=1);

namespace Tests\Feature\Expenses;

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
 * Bootstraps the expenses module + a real sqlite company database for the
 * company-tier expenses API tests.
 *
 * The company database uses only the sqlite-compatible subset the module needs:
 * foundation, 01_company reference tables and the accounting / expenses company
 * migrations. The module's Spatie permissions are read from
 * payloads/permissions.yaml and granted to the management user (expenses is not
 * part of the core PermissionRegistry).
 *
 * The company DB is pinned to database/ibiz_exptest_c<id> so this suite never
 * collides with other streams that use database/ibiz_test_c<id>.
 */
trait InteractsWithExpensesCompany
{
    protected AppModule $expensesModule;

    protected function installExpensesModule(): void
    {
        $this->expensesModule = AppModule::create([
            'key' => 'expenses',
            'module_key' => 'expenses',
            'display_name' => 'Expenses',
            'component_name' => 'TenantExpenses',
            'realms' => ['company'],
            'is_system' => false,
            'is_active' => true,
            'version' => '1.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
            'table_prefixes' => ['exp_'],
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->expensesModule->id,
            'status' => 'enabled',
            'version' => '1.0.0',
            'installed_at' => now(),
        ]);

        $permissions = app(ModuleManifestParser::class)
            ->parsePermissions(base_path('packages/modules/expenses'));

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
        $dbPath = database_path('ibiz_exptest_c'.$companyId);

        DB::purge('company');

        if (is_file($dbPath)) {
            @unlink($dbPath);
        }

        touch($dbPath);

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
                base_path('packages/modules/masters/database/migrations/company'),
                base_path('packages/modules/accounting/database/migrations/company'),
                base_path('packages/modules/tax/database/migrations/company'),
                base_path('packages/modules/parties/database/migrations/company'),
                base_path('packages/modules/expenses/database/migrations/company'),
            ],
            '--force' => true,
            '--realpath' => true,
        ]);

        $this->seedExpensesChart();

        DB::purge('company');
    }

    /**
     * Seed the existing ledger bridges the expense posting resolves against
     * (all are part of the platform chart of accounts).
     */
    protected function seedExpensesChart(): void
    {
        $company = DB::connection('company');

        foreach ([
            ['PURCHASE', 'Purchase Account'],
            ['SUNDRY_CREDITORS', 'Sundry Creditors'],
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

    protected function cleanupCompanyDatabase(): void
    {
        DB::purge('company');
        config()->offsetUnset('database.connections.company');

        foreach (glob(database_path('ibiz_exptest_c*')) ?: [] as $file) {
            @unlink($file);
        }
    }
}
