<?php

namespace Database\Seeders\Tenant;

class SeedReport
{
    /** @var array<string, bool> */
    public static array $seededTables = [];

    /** @var array<string, bool> */
    public static array $missingTables = [];

    /** @var array<string, bool> */
    public static array $missingColumns = [];

    public static function reset(): void
    {
        self::$seededTables = [];
        self::$missingTables = [];
        self::$missingColumns = [];
    }

    public static function addSeededTable(string $table): void
    {
        self::$seededTables[$table] = true;
    }

    public static function addMissingTable(string $table): void
    {
        self::$missingTables[$table] = true;
    }

    public static function addMissingColumn(string $table, string $column): void
    {
        self::$missingColumns[$table.'.'.$column] = true;
    }

    /**
     * @return array{seeded_tables: string[], missing_tables: string[], missing_columns: string[]}
     */
    public static function snapshot(): array
    {
        $seededTables = array_keys(self::$seededTables);
        $missingTables = array_keys(self::$missingTables);
        $missingColumns = array_keys(self::$missingColumns);

        sort($seededTables);
        sort($missingTables);
        sort($missingColumns);

        return [
            'seeded_tables' => $seededTables,
            'missing_tables' => $missingTables,
            'missing_columns' => $missingColumns,
        ];
    }
}
