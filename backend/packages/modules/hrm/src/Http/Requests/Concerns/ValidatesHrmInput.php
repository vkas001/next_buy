<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Http\Requests\Concerns;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shared validation fragments for HRM Form Requests.
 *
 * HRM must not import another module's models (plan §3.1), so platform
 * references that live in other modules' tables (branches, users) are checked
 * against the active company connection with an explicit query rather than a
 * model-based `Rule::exists`.
 */
trait ValidatesHrmInput
{
    /**
     * A validator closure asserting the value exists in a company-tier table.
     */
    protected function companyExists(string $table, string $column = 'id'): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($table, $column): void {
            if ($value === null || $value === '') {
                return;
            }

            $query = DB::connection('company')->table($table)->where($column, $value);

            if (Schema::connection('company')->hasColumn($table, 'deleted_at')) {
                $query->whereNull('deleted_at');
            }

            if (! $query->exists()) {
                $fail("The selected {$attribute} is invalid.");
            }
        };
    }
}
