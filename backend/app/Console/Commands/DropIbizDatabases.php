<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Drop every ibiz-associated database (central, tenant and company tiers).
 *
 * `composer fresh` runs `migrate:fresh` first, which wipes the central registry
 * — so `seed:test-environment` no longer knows about the tenant/company
 * databases created by a previous run and fails with "database already exists".
 * Dropping the databases up front (and recreating an empty central database for
 * `migrate:fresh` to use) makes the reset deterministic.
 */
class DropIbizDatabases extends Command
{
    protected $signature = 'db:drop-ibiz
        {--force : Skip the production confirmation prompt}';

    protected $description = 'Drop all ibiz-associated databases (central, tenant, company)';

    public function handle(): int
    {
        $prefix = (string) config('tenancy.database.prefix', 'ibiz_');

        if ($prefix === '') {
            $this->error('Refusing to run: tenancy.database.prefix is empty (would match every database).');

            return self::FAILURE;
        }

        $centralDatabase = (string) (config('database.connections.central.database')
            ?? config('database.connections.mysql.database')
            ?? '');

        if (app()->environment('production') && ! $this->option('force')) {
            if (! $this->confirm("Drop every `{$prefix}*` database, including `{$centralDatabase}`?", false)) {
                $this->warn('Aborted.');

                return self::SUCCESS;
            }
        }

        $pattern = str_replace(['_', '%'], ['\\_', '\\%'], $prefix).'%';
        $rows = DB::select(
            'SELECT SCHEMA_NAME AS name FROM information_schema.SCHEMATA WHERE SCHEMA_NAME LIKE ? ORDER BY SCHEMA_NAME',
            [$pattern],
        );

        $dropped = 0;

        foreach ($rows as $row) {
            $name = $row->name;

            try {
                DB::statement('DROP DATABASE `'.str_replace('`', '', $name).'`');
                $this->line("  dropped {$name}");
                $dropped++;
            } catch (Throwable $e) {
                $this->error("  failed to drop {$name}: {$e->getMessage()}");
            }
        }

        if ($centralDatabase !== '' && in_array($centralDatabase, array_column($rows, 'name'), true)) {
            $charset = (string) config('database.connections.central.charset', 'utf8mb4');
            $collation = (string) config('database.connections.central.collation', 'utf8mb4_unicode_ci');

            DB::statement(
                "CREATE DATABASE `{$centralDatabase}` CHARACTER SET {$charset} COLLATE {$collation}"
            );
            $this->line("  recreated empty central database {$centralDatabase}");
        }

        $this->info("Dropped {$dropped} ibiz database(s).");

        return self::SUCCESS;
    }
}
