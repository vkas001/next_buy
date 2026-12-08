<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

trait AppliesSchemaAwareFilters
{
    protected function tableHasColumn(Model|string $modelOrTable, string $column): bool
    {
        $table = is_string($modelOrTable) ? $modelOrTable : $modelOrTable->getTable();

        return Schema::hasColumn($table, $column);
    }

    protected function applyFilterIfColumnExists(Builder $query, string $column, mixed $value): Builder
    {
        if ($value === null || $value === '') {
            return $query;
        }

        $model = $query->getModel();
        if ($this->tableHasColumn($model, $column)) {
            $query->where($column, $value);
        }

        return $query;
    }

    protected function keepOnlyExistingColumns(array $payload, Model|string $modelOrTable): array
    {
        $table = is_string($modelOrTable) ? $modelOrTable : $modelOrTable->getTable();
        $columns = Schema::getColumnListing($table);

        return array_intersect_key($payload, array_flip($columns));
    }
}
