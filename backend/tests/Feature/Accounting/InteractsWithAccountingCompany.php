<?php

declare(strict_types=1);

namespace Tests\Feature\Accounting;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use App\Services\Modules\ModuleManifestParser;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Bootstraps the accounting module + a real sqlite company database for the
 * bank-reconciliation API tests. The company DB uses the sqlite-compatible
 * subset the reconciliation needs: foundation, 01_company, and the accounting /
 * masters / tax company migrations.
 *
 * Uses a dedicated tenant DB (`ibiz_bktest` + `ibiz_bktest_c*`) so concurrent
 * sibling runs never collide on the shared database/ibiz_test.
 */
trait InteractsWithAccountingCompany
{
    protected AppModule $accountingModule;

    /** @var array<string, int> */
    protected array $fixtures = [];

    protected int $voucherTypeId;

    protected function installAccountingModule(): void
    {
        $this->accountingModule = AppModule::create([
            'key' => 'accounting',
            'module_key' => 'accounting',
            'display_name' => 'Accounting',
            'component_name' => null,
            'realms' => ['company'],
            'is_system' => true,
            'is_active' => true,
            'version' => '1.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
            'table_prefixes' => ['account_', 'bank_', 'voucher_', 'tds_'],
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->accountingModule->id,
            'status' => 'enabled',
            'version' => '1.0.0',
            'installed_at' => now(),
        ]);

        $permissions = app(ModuleManifestParser::class)
            ->parsePermissions(base_path('packages/modules/accounting'));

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
        $dbPath = database_path('ibiz_bktest_c'.$companyId);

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
                base_path('packages/modules/accounting/database/migrations/company'),
                base_path('packages/modules/masters/database/migrations/company'),
                base_path('packages/modules/tax/database/migrations/company'),
            ],
            '--force' => true,
            '--realpath' => true,
        ]);

        DB::purge('company');
    }

    /**
     * Seed the chart bridge + a voucher type the reconciliation needs.
     *
     * @return array<string, int>
     */
    protected function seedAccountingFixtures(): array
    {
        $ids = [];

        $this->withinCompanyContext(function () use (&$ids): void {
            $company = DB::connection('company');

            $ids['bank_account'] = (int) $company->table('company_accounts')->insertGetId([
                'account_id' => 101,
                'code' => 'BANK',
                'alias' => 'Bank',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $ids['sales_account'] = (int) $company->table('company_accounts')->insertGetId([
                'account_id' => 102,
                'code' => 'SALES',
                'alias' => 'Sales',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->voucherTypeId = (int) $company->table('voucher_types')->insertGetId([
                'code' => 'JV',
                'name' => 'Journal Voucher',
                'affects_inventory' => 'no',
                'affects_accounting' => 'yes',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->fixtures = $ids;

        return $ids;
    }

    /**
     * Insert a posted voucher + one ledger line on a company account.
     */
    protected function createLedgerLine(int $companyAccountId, string $type, int $amount, string $date, string $number): int
    {
        return $this->withinCompanyContext(function () use ($companyAccountId, $type, $amount, $date, $number): int {
            $company = DB::connection('company');

            $voucherId = (int) $company->table('vouchers')->insertGetId([
                'voucher_type_id' => $this->voucherTypeId,
                'number' => $number,
                'date' => $date,
                'narration' => 'Test entry',
                'source_type' => 'manual',
                'source_id' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return (int) $company->table('voucher_details')->insertGetId([
                'voucher_id' => $voucherId,
                'company_account_id' => $companyAccountId,
                'type' => $type,
                'amount' => $amount,
                'narration' => 'Test line',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    protected function authCompany(): static
    {
        return $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->company->id);
    }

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

        foreach (glob(database_path('ibiz_bktest_c*')) ?: [] as $file) {
            @unlink($file);
        }
    }
}
