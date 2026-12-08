<?php

declare(strict_types=1);

namespace Tests\Feature\Purchase;

use App\Services\Tenancy\CompanyDatabaseManager;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Boots a real MySQL company database for the purchase HTTP/service tests.
 *
 * The company-tier migrations use MySQL-only DDL (virtual generated columns,
 * enum, InnoDB foreign keys), so a file-based sqlite company DB cannot be
 * provisioned. Rather than depend on CompanyDatabaseManager::provision (which
 * creates the DB through the tenancy connection), this trait points the
 * `company` connection straight at a dedicated MySQL schema and runs the
 * company migration set directly.
 *
 * The schema is prepared once per process; each test runs inside a company
 * transaction that is rolled back in tearDown.
 */
trait InteractsWithPurchaseCompanyDatabase
{
    protected int $purchaseCompanyId = 1;

    protected string $purchaseCompanyDatabase = 'ibiz_test_purchase_module';

    /**
     * Run a callback with tenancy + the active company so every CompanyScoped
     * model resolves to the `company` connection.
     */
    protected function withinCompany(callable $callback): mixed
    {
        tenancy()->initialize($this->tenant);
        config(['tenant.company_id' => $this->purchaseCompanyId]);

        // Mirror a live company request: the default (tenant-tier) connection
        // stays on the tenant database; only CompanyScoped models opt into the
        // `company` connection. Force it on the resolver as well as config so
        // tenant-scoped models (e.g. Account) resolve to the tenant DB.
        DB::setDefaultConnection('tenant');

        try {
            return $callback();
        } finally {
            config(['tenant.company_id' => null]);
            tenancy()->end();
        }
    }

    protected function bootPurchaseCompanyDatabase(): void
    {
        $base = (array) config('database.connections.mysql');

        config([
            'database.connections.company' => array_merge($base, [
                'database' => $this->purchaseCompanyDatabase,
            ]),
            'database.connections.company_admin' => array_merge($base, [
                'database' => 'mysql',
            ]),
        ]);

        DB::purge('company');
        DB::purge('company_admin');

        $admin = DB::connection('company_admin');

        $admin->statement(sprintf(
            'CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
            $this->purchaseCompanyDatabase
        ));

        if (! $this->purchaseCompanySchemaReady()) {
            $admin->statement(sprintf('DROP DATABASE IF EXISTS `%s`', $this->purchaseCompanyDatabase));
            $admin->statement(sprintf(
                'CREATE DATABASE `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
                $this->purchaseCompanyDatabase
            ));
            DB::purge('company');

            $exitCode = Artisan::call('migrate', [
                '--database' => 'company',
                '--path' => $this->purchaseCompanyMigrationPaths(),
                '--force' => true,
                '--realpath' => true,
            ]);

            if ($exitCode !== 0) {
                throw new RuntimeException('Company test migrations failed: '.trim(Artisan::output()));
            }
        }

        DB::connection('company')->beginTransaction();
    }

    protected function rollbackPurchaseCompanyDatabase(): void
    {
        $connection = DB::connection('company');

        while ($connection->transactionLevel() > 0) {
            $connection->rollBack();
        }
    }

    private function purchaseCompanySchemaReady(): bool
    {
        foreach (['supplier_payments', 'purchase_return_items', 'vouchers', 'voucher_details', 'stock_transactions', 'stock_reservations', 'tds_entries'] as $table) {
            if (! Schema::connection('company')->hasTable($table)) {
                return false;
            }
        }

        // Column-level readiness: new module columns must trigger a rebuild of
        // the persistent test schema (a bare table check would not).
        if (! Schema::connection('company')->hasColumn('stock_transactions', 'quantity_in_unit')) {
            return false;
        }

        if (! Schema::connection('company')->hasColumn('stock_batches', 'branch_id')) {
            return false;
        }

        if (! Schema::connection('company')->hasColumn('item_types', 'has_batches')) {
            return false;
        }

        return true;
    }

    /**
     * @return array<int, string>
     */
    private function purchaseCompanyMigrationPaths(): array
    {
        $paths = app(CompanyDatabaseManager::class)->companyMigrationPaths();

        // The tamper-protection triggers are irrelevant to these tests and the
        // most likely migration to fail on a non-production MySQL flavour.
        return array_values(array_filter(
            $paths,
            fn (string $path): bool => ! str_contains($path, '21_triggers')
        ));
    }
}
