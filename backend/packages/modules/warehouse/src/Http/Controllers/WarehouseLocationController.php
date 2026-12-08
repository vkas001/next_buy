<?php

declare(strict_types=1);

namespace Ibiz\Modules\Warehouse\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Warehouse\Http\Resources\WarehouseLocationResource;
use Ibiz\Modules\Warehouse\Models\WarehouseLocation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WarehouseLocationController extends ModuleCrudController
{
    protected string $model = WarehouseLocation::class;

    protected string $resource = WarehouseLocationResource::class;

    protected string $label = 'Warehouse location';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'code'];

    /** @var array<int, string> */
    protected array $orderBy = ['code'];

    protected bool $supportsActiveFilter = true;

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('type')) {
            $query->where('type', (string) $request->input('type'));
        }

        if ($request->filled('parent_id')) {
            $query->where('parent_id', (int) $request->input('parent_id'));
        }

        if ($request->filled('branch_id')) {
            $query->where('branch_id', (int) $request->input('branch_id'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'parent_id' => ['nullable', 'integer', Rule::exists(WarehouseLocation::class, 'id')],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'type' => ['required', Rule::in(WarehouseLocation::TYPES)],
            'code' => ['required', 'string', 'max:80', Rule::unique(WarehouseLocation::class, 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ];
    }
}
