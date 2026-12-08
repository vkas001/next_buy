<?php

declare(strict_types=1);

namespace App\Support\Modules;

use App\Models\AppModule;
use Illuminate\Support\Facades\Schema;

/**
 * Database helpers for module lifecycle.
 *
 * Detects whether a module's tables already exist on a given connection, so
 * `module:install` can skip re-migrating modules that were extracted from the
 * monolith (their migrations already ran on existing DBs).
 */
class ModuleDatabase
{
    /**
     * Table prefixes this module owns (from module.yaml `table_prefixes`).
     *
     * @return array<int, string>
     */
    public static function tablePrefixes(string $moduleKey): array
    {
        $module = AppModule::query()
            ->where('key', $moduleKey)
            ->first();

        return $module?->table_prefixes ?? [];
    }

    /**
     * True when the module's tables do NOT exist yet on this connection.
     *
     * Detection uses a `{prefix}_core_marker` table that each module ships in
     * its first migration. When any marker table exists, the module is already
     * installed for that tier and migration should be skipped.
     */
    public static function needsMigrations(string $moduleKey, string $connection): bool
    {
        $prefixes = self::tablePrefixes($moduleKey);

        if (empty($prefixes)) {
            // No prefixes declared → nothing to check → assume needs migration.
            return true;
        }

        foreach ($prefixes as $prefix) {
            $prefix = rtrim((string) $prefix, '_');

            if (Schema::connection($connection)->hasTable("{$prefix}_core_marker")) {
                return false; // already installed
            }
        }

        return true; // none of the module's tables exist → needs migration
    }
}
