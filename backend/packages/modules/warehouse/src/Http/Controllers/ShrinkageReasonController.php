<?php

declare(strict_types=1);

namespace Ibiz\Modules\Warehouse\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Warehouse\Http\Resources\ShrinkageReasonResource;
use Ibiz\Modules\Warehouse\Models\ShrinkageReason;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ShrinkageReasonController extends ModuleCrudController
{
    protected string $model = ShrinkageReason::class;

    protected string $resource = ShrinkageReasonResource::class;

    protected string $label = 'Shrinkage reason';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'code'];

    /** @var array<int, string> */
    protected array $orderBy = ['name'];

    protected bool $supportsActiveFilter = true;

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('category')) {
            $query->where('category', (string) $request->input('category'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'code' => ['required', 'string', 'max:60', Rule::unique(ShrinkageReason::class, 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(ShrinkageReason::CATEGORIES)],
            'is_active' => ['boolean'],
        ];
    }
}
