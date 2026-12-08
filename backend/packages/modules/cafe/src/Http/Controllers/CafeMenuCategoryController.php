<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Cafe\Http\Resources\CafeMenuCategoryResource;
use Ibiz\Modules\Cafe\Models\CafeMenuCategory;
use Illuminate\Validation\Rule;

class CafeMenuCategoryController extends ModuleCrudController
{
    protected string $model = CafeMenuCategory::class;

    protected string $resource = CafeMenuCategoryResource::class;

    protected string $label = 'Cafe menu category';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'code'];

    /** @var array<int, string> */
    protected array $orderBy = ['sort_order', 'name'];

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:60', Rule::unique(CafeMenuCategory::class, 'code')->ignore($id)],
            'description' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ];
    }
}
