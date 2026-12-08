<?php

declare(strict_types=1);

namespace Tests\Feature\ReportsAnalytics;

use Closure;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Bootstraps a real sqlite company database for the reports-analytics report
 * providers (ledger, inventory movement and sales tables).
 *
 * The company DB is pinned to database/ibiz_reptest_c<id> so this suite never
 * collides with other streams that use database/ibiz_test_c<id>.
 */
trait InteractsWithReportsCompany
{
    protected function provisionCompanyDatabase(int $companyId): void
    {
        $dbPath = database_path('ibiz_reptest_c'.$companyId);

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
                database_path('migrations/tenant/12_promotion'),
                database_path('migrations/tenant/14_terminal'),
                base_path('packages/modules/accounting/database/migrations/company'),
                base_path('packages/modules/inventory/database/migrations/company'),
                base_path('packages/modules/masters/database/migrations/company'),
                base_path('packages/modules/tax/database/migrations/company'),
                base_path('packages/modules/sales/database/migrations/company'),
            ],
            '--force' => true,
            '--realpath' => true,
        ]);

        DB::purge('company');
    }

    /**
     * Run a callback with the tenant initialized and the company connection
     * active (mirrors the report providers' own environment).
     */
    protected function onCompany(int $companyId, Closure $callback): mixed
    {
        return $this->withinTenant(function () use ($companyId, $callback): mixed {
            config(['tenant.company_id' => $companyId]);

            return $callback();
        });
    }

    protected function cleanupCompanyDatabase(): void
    {
        DB::purge('company');
        config()->offsetUnset('database.connections.company');

        foreach (glob(database_path('ibiz_reptest_c*')) ?: [] as $file) {
            @unlink($file);
        }
    }
}
