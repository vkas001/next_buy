<?php

namespace Ibiz\Modules\Masters\Services;

use Ibiz\Modules\Masters\Models\LookupValue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Validation, list filtering and protection rules for lookup values.
 */
class LookupValueService
{
    /**
     * @return array<string, mixed>
     */
    public function rules(?int $id = null): array
    {
        $withinGroup = fn (string $column) => Rule::unique(LookupValue::class, $column)
            ->where(fn ($q) => $q->where('group_key', request('group_key')))
            ->ignore($id);

        return [
            'group_key' => 'required|string|max:100',
            'label' => ['required', 'string', 'max:255', $withinGroup('label')],
            'label_alias' => 'nullable|string|max:255',
            'value' => ['required', 'string', 'max:255', $withinGroup('value')],
            'sort_order' => 'nullable|integer',
            'is_active' => 'boolean',
        ];
    }

    public function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('group_key')) {
            $query->where('group_key', $request->string('group_key')->toString());
        }
    }

    public function isProtected(Model $row): bool
    {
        return false;
    }
}
