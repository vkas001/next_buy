<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Events\TenantDatabaseProvisioned;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Manages the lifecycle of the tenant-tier databases
 * (one database per tenant, named "ibiz_<tenant_id>").
 */
class TenantDatabaseManager
{
    /**
     * Get the database name for the given tenant.
     */
    public function databaseName(string $tenantId): string
    {
        return config('tenancy.database.prefix', 'ibiz_').$tenantId.config('tenancy.database.suffix', '');
    }

    /**
     * Determine whether the tenant database already exists on the server.
     */
    public function exists(string $tenantId): bool
    {
        $databaseName = $this->databaseName($tenantId);

        try {
            $results = DB::connection('central')->select(
                'SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?',
                [$databaseName]
            );

            return count($results) > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Create the tenant database.
     */
    public function create(string $tenantId): bool
    {
        if ($this->exists($tenantId)) {
            return false;
        }

        $databaseName = $this->databaseName($tenantId);

        try {
            DB::connection('central')->statement(
                "CREATE DATABASE `{$databaseName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
            );

            return true;
        } catch (\Throwable $exception) {
            throw new RuntimeException(
                "Failed to create tenant database [{$databaseName}] for tenant [{$tenantId}].",
                0,
                $exception
            );
        }
    }

    /**
     * Drop the tenant database.
     */
    public function drop(string $tenantId): void
    {
        $databaseName = $this->databaseName($tenantId);

        try {
            DB::connection('central')->statement("DROP DATABASE IF EXISTS `{$databaseName}`");
        } catch (\Throwable $exception) {
            throw new RuntimeException(
                "Failed to drop tenant database [{$databaseName}] for tenant [{$tenantId}].",
                0,
                $exception
            );
        }
    }

    /**
     * Point the "tenant" connection at the tenant database, cloning the
     * central connection config as a base.
     */
    public function setTenantConnection(string $tenantId): void
    {
        $centralConnection = config('database.connections.'.config('tenancy.database.central_connection', 'central'));

        config([
            'database.connections.tenant' => array_merge($centralConnection ?? [], [
                'database' => $this->databaseName($tenantId),
            ]),
        ]);

        DB::purge('tenant');
    }

    /**
     * Run the tenant-tier migration set against the tenant database.
     *
     * Only the foundation (00_foundation) and company/shared (01_company)
     * migration folders run here. Operational migrations run in the
     * per-company database via CompanyDatabaseManager.
     */
    public function migrate(string $tenantId): void
    {
        $this->setTenantConnection($tenantId);

        Artisan::call('migrate', [
            '--database' => 'tenant',
            '--path' => $this->tenantMigrationPaths(),
            '--force' => true,
            '--realpath' => true,
        ]);
    }

    /**
     * Tenant-tier migration folders (shared reference tables only).
     */
    public function tenantMigrationPaths(): array
    {
        $folders = [
            '00_foundation',
            '01_tenant',
        ];

        return array_map(fn (string $folder) => database_path("migrations/tenant/{$folder}"), $folders);
    }

    /**
     * Seed the tenant database.
     */
    public function seed(string $tenantId): void
    {
        $this->setTenantConnection($tenantId);

        Artisan::call('db:seed', [
            '--database' => 'tenant',
            '--class' => 'TenantDatabaseSeeder',
            '--force' => true,
        ]);
    }

    /**
     * Provision the tenant database: create, migrate and seed it.
     *
     * Fires progress events so the frontend can display real step labels.
     */
    public function provision(string $tenantId): void
    {
        event(new TenantDatabaseProvisioned($tenantId, 'creating', 'Creating tenant database...'));

        $dbCreated = $this->create($tenantId);

        if (! $dbCreated && $this->isDatabaseProvisioned($tenantId)) {
            event(new TenantDatabaseProvisioned($tenantId, 'complete', 'Database already provisioned'));

            return;
        }

        event(new TenantDatabaseProvisioned($tenantId, 'migrating', 'Running tenant migrations...'));
        $this->migrate($tenantId);

        event(new TenantDatabaseProvisioned($tenantId, 'seeding', 'Seeding tenant data...'));
        $this->seed($tenantId);

        event(new TenantDatabaseProvisioned($tenantId, 'complete', 'Tenant database provisioned successfully'));
    }

    /**
     * Check whether the tenant database has already been provisioned
     * (i.e. the migrations table exists and has at least one entry).
     */
    public function isDatabaseProvisioned(string $tenantId): bool
    {
        $databaseName = $this->databaseName($tenantId);

        try {
            $results = DB::connection('central')->select(
                'SELECT COUNT(*) AS cnt FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
                [$databaseName, 'migrations']
            );

            if (count($results) === 0 || (int) $results[0]->cnt === 0) {
                return false;
            }

            $rows = DB::connection('central')->select(
                "SELECT COUNT(*) AS cnt FROM `{$databaseName}`.`migrations`"
            );

            return count($rows) > 0 && (int) $rows[0]->cnt > 0;
        } catch (\Throwable) {
            return false;
        }
    }
}
