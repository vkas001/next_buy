<?php

namespace Database\Seeders\Tenant\Concerns;

use Database\Seeders\Tenant\SeedReport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait SeederSupport
{
    /** @var array<string, array<string, bool>> */
    protected static array $columnCache = [];

    protected function hasTable(string $table): bool
    {
        $exists = Schema::hasTable($table);
        if (! $exists) {
            SeedReport::addMissingTable($table);
        }

        return $exists;
    }

    protected function hasColumn(string $table, string $column): bool
    {
        if (! isset(self::$columnCache[$table])) {
            if (! Schema::hasTable($table)) {
                SeedReport::addMissingTable($table);

                return false;
            }

            $columns = Schema::getColumnListing($table);
            self::$columnCache[$table] = array_fill_keys($columns, true);
        }

        $exists = isset(self::$columnCache[$table][$column]);
        if (! $exists) {
            SeedReport::addMissingColumn($table, $column);
        }

        return $exists;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function filterColumns(string $table, array $data): array
    {
        $filtered = [];
        foreach ($data as $column => $value) {
            if ($this->hasColumn($table, $column)) {
                $filtered[$column] = $value;
            }
        }

        return $filtered;
    }

    /**
     * Company ids to seed for. Company-tier databases do NOT carry a
     * `companies` table (it lives in the tenant DB), so when the table is
     * missing or empty this falls back to the active company context
     * (`tenant.company_id`, set by CompanyDatabaseManager::seed()/the company
     * middleware). Without the fallback the seeders looped over nothing.
     *
     * @return list<int>
     */
    protected function companyIds(): array
    {
        $ids = [];

        if ($this->hasTable('companies')) {
            $ids = DB::table('companies')->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        if ($ids === []) {
            $active = config('tenant.company_id');

            if ($active !== null) {
                $ids = [(int) $active];
            }
        }

        return $ids;
    }

    protected function defaultBranchId(?int $companyId): ?int
    {
        if (! $this->hasTable('branches')) {
            return null;
        }

        $query = DB::table('branches')->select('id');
        if ($companyId !== null && $this->hasColumn('branches', 'company_id')) {
            $query->where('company_id', $companyId);
        }
        if ($this->hasColumn('branches', 'is_active')) {
            $query->orderByDesc('is_active');
        }

        $branchId = $query->orderBy('id')->value('id');

        return $branchId !== null ? (int) $branchId : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function upsertByName(
        string $table,
        ?int $companyId,
        string $name,
        array $data,
        ?int $branchId = null
    ): void {
        if (! $this->hasTable($table)) {
            return;
        }

        // Resolve the name/label column dynamically
        $nameColumn = $this->hasColumn($table, 'name') ? 'name' : ($this->hasColumn($table, 'label') ? 'label' : null);
        if ($nameColumn === null) {
            return;
        }

        $scope = [$nameColumn => $name];
        if ($this->hasColumn($table, 'company_id') && $companyId !== null) {
            $scope['company_id'] = $companyId;
        }
        if ($this->hasColumn($table, 'branch_id') && $branchId !== null) {
            $scope['branch_id'] = $branchId;
        }

        // Map incoming 'name' payload key to the actual column if different
        $mappedData = $data;
        if ($nameColumn !== 'name' && array_key_exists('name', $mappedData)) {
            $mappedData[$nameColumn] = $mappedData['name'];
            unset($mappedData['name']);
        }

        $payload = $this->filterColumns($table, array_merge($scope, $mappedData, $this->timestampsIfPresent($table)));
        if ($payload === []) {
            return;
        }

        DB::table($table)->updateOrInsert($scope, $payload);
        SeedReport::addSeededTable($table);
    }

    protected function idByName(string $table, ?int $companyId, string $name, ?int $branchId = null): ?int
    {
        if (! $this->hasTable($table) || ! $this->hasColumn($table, 'name')) {
            return null;
        }

        $query = DB::table($table)->where('name', $name);

        if ($this->hasColumn($table, 'company_id') && $companyId !== null) {
            $query->where('company_id', $companyId);
        }

        if ($this->hasColumn($table, 'branch_id') && $branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        $id = $query->value('id');

        return $id !== null ? (int) $id : null;
    }

    protected function accountGroupId(?int $companyId, string $name, ?int $branchId = null): ?int
    {
        return $this->idByName('account_groups', $companyId, $name, $branchId);
    }

    protected function accountId(?int $companyId, string $name, ?int $branchId = null): ?int
    {
        return $this->idByName('accounts', $companyId, $name, $branchId);
    }

    protected function taxCategoryId(?int $companyId, string $name, ?int $branchId = null): ?int
    {
        return $this->idByName('tax_categories', $companyId, $name, $branchId);
    }

    /**
     * @return array<string, string>
     */
    protected function timestampsIfPresent(string $table): array
    {
        $timestamps = [];
        $now = now()->toDateTimeString();

        if ($this->hasColumn($table, 'created_at')) {
            $timestamps['created_at'] = $now;
        }

        if ($this->hasColumn($table, 'updated_at')) {
            $timestamps['updated_at'] = $now;
        }

        return $timestamps;
    }

    protected function hasSingleColumnUniqueIndex(string $table, string $column): bool
    {
        if (! $this->hasTable($table)) {
            return false;
        }

        $database = (string) DB::connection()->getDatabaseName();
        $rows = DB::select(
            'SELECT index_name, non_unique, column_name, seq_in_index
             FROM information_schema.statistics
             WHERE table_schema = ? AND table_name = ?
             ORDER BY index_name, seq_in_index',
            [$database, $table]
        );

        $grouped = [];
        foreach ($rows as $row) {
            $indexName = (string) ($this->rowValue($row, 'index_name') ?? '');
            if ($indexName === '' || $indexName === 'PRIMARY') {
                continue;
            }

            $grouped[$indexName]['non_unique'] = (int) ($this->rowValue($row, 'non_unique') ?? 1);
            $grouped[$indexName]['columns'][] = strtolower((string) ($this->rowValue($row, 'column_name') ?? ''));
        }

        foreach ($grouped as $index) {
            if (($index['non_unique'] ?? 1) !== 0) {
                continue;
            }

            $columns = $index['columns'] ?? [];
            if (count($columns) === 1 && $columns[0] === strtolower($column)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return string[]
     */
    protected function enumValues(string $table, string $column): array
    {
        if (! $this->hasTable($table) || ! $this->hasColumn($table, $column)) {
            return [];
        }

        $database = (string) DB::connection()->getDatabaseName();
        $row = DB::selectOne(
            'SELECT COLUMN_TYPE
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?
             LIMIT 1',
            [$database, $table, $column]
        );

        $columnType = (string) ($this->rowValue($row ?? [], 'COLUMN_TYPE') ?? '');
        if (! str_starts_with(strtolower($columnType), 'enum(')) {
            return [];
        }

        preg_match_all("/'([^']+)'/", $columnType, $matches);

        return $matches[1] ?? [];
    }

    protected function rowValue(object|array $row, string $key): mixed
    {
        foreach ((array) $row as $column => $value) {
            if (strcasecmp((string) $column, $key) === 0) {
                return $value;
            }
        }

        return null;
    }
}
