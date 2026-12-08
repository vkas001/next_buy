<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use App\Models\Tenant;
use App\Services\Tenancy\CompanyDatabaseManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ModuleUninstallCommand extends Command
{
    protected $signature = 'module:uninstall
                            {key : Module key from app_modules.key}
                            {--hard : Rollback migrations and drop tables (permanent data loss)}
                            {--force : Bypass is_system guard}';

    protected $description = 'Uninstall a module: deactivate it, remove install rows, optionally rollback migrations.';

    public function handle(): int
    {
        $key = $this->argument('key');
        $module = AppModule::query()->where('key', $key)->first();

        if (! $module) {
            $this->error("Module [{$key}] not found in app_modules.");

            return self::FAILURE;
        }

        if ($module->is_system && ! $this->option('force')) {
            $this->error("Module [{$key}] is a system module and cannot be uninstalled. Use --force to override.");

            return self::FAILURE;
        }

        return $this->option('hard') ? $this->hardUninstall($module) : $this->softUninstall($module);
    }

    protected function softUninstall(AppModule $module): int
    {
        $key = $module->key;

        DB::connection($module->getConnectionName())->transaction(function () use ($module): void {
            $module->update(['is_active' => false]);
            InstalledAppModule::query()
                ->where('app_module_id', $module->id)
                ->delete();
        });

        $this->info("Module [{$key}] deactivated (soft uninstall).");

        return self::SUCCESS;
    }

    protected function hardUninstall(AppModule $module): int
    {
        $key = $module->key;

        $this->warn("HARD UNINSTALL: tables and data for [{$key}] will be PERMANENTLY LOST.");

        if (! $this->confirm('Are you sure you want to proceed?')) {
            $this->info('Aborted.');

            return self::FAILURE;
        }

        // Rollback migrations per tier (iterate registered migration paths
        // that were provided by the module). Since we don't have a reliable
        // way to discover the module's paths at uninstall time, we rely on
        // the `table_prefixes` column to identify and drop the tables.

        $prefixes = $module->table_prefixes ?? [];

        if (! empty($prefixes)) {
            $this->dropModuleTables($module, $prefixes);
        }

        $module->delete();
        InstalledAppModule::query()->where('app_module_id', $module->id)->delete();

        $this->info("Module [{$key}] hard-uninstalled.");

        return self::SUCCESS;
    }

    /**
     * Drop all tables whose name starts with any of the module's prefixes,
     * across the central DB, each active tenant DB, and each company DB.
     */
    protected function dropModuleTables(AppModule $module, array $prefixes): void
    {
        $centralConn = config('tenancy.database.central_connection', 'central');

        $this->dropPrefixedTables($centralConn, $prefixes);

        $tenantIds = Tenant::query()->where('is_active', true)->pluck('id')->all();

        foreach ($tenantIds as $tid) {
            $tenant = Tenant::find($tid);

            if (! $tenant) {
                continue;
            }

            tenancy()->initialize($tenant);

            try {
                $this->dropPrefixedTables('tenant', $prefixes);

                $companyIds = DB::connection('tenant')->table('companies')->where('is_active', true)->pluck('id');

                foreach ($companyIds as $companyId) {
                    app(CompanyDatabaseManager::class)
                        ->setCompanyConnection((int) $companyId, $tid);
                    $this->dropPrefixedTables('company', $prefixes);
                }
            } finally {
                tenancy()->end();
            }
        }
    }

    protected function dropPrefixedTables(string $connection, array $prefixes): void
    {
        try {
            $schema = DB::connection($connection)->getSchemaBuilder();
            $tables = $schema->getAllTables();

            $toDrop = [];

            foreach ($tables as $table) {
                $name = $this->tableName($table, $connection);

                foreach ($prefixes as $prefix) {
                    if (str_starts_with($name, $prefix)) {
                        $toDrop[] = $name;
                        break;
                    }
                }
            }

            foreach ($toDrop as $table) {
                $schema->drop($table);
                $this->line("  Dropped table [{$table}] on [{$connection}].");
            }
        } catch (\Throwable $e) {
            $this->warn("  Could not process connection [{$connection}]: {$e->getMessage()}");
        }
    }

    protected function tableName(mixed $table, string $connection): string
    {
        if (is_string($table)) {
            return $table;
        }

        $dbName = DB::connection($connection)->getDatabaseName();

        $candidates = [
            $table->{'Tables_in_'.$dbName} ?? null,
            $table->name ?? null,
            $table->TABLE_NAME ?? null,
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && $candidate !== '') {
                return $candidate;
            }
        }

        $first = (array) $table;

        return is_string(reset($first)) ? reset($first) : (string) $table;
    }
}
