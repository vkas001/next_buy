<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Cafe\Http\Resources\CafeModifierGroupResource;
use Ibiz\Modules\Cafe\Models\CafeModifierGroup;
use Illuminate\Validation\Rule;

class CafeModifierGroupController extends ModuleCrudController
{
    protected string $model = CafeModifierGroup::class;

    protected string $resource = CafeModifierGroupResource::class;

    protected string $label = 'Cafe modifier group';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'code'];

    /** @var array<int, string> */
    protected array $orderBy = ['sort_order', 'name'];

    /** @var array<int, string> */
    protected array $with = ['modifiers'];

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:60', Rule::unique(CafeModifierGroup::class, 'code')->ignore($id)],
            'selection_type' => ['nullable', Rule::in(CafeModifierGroup::SELECTION_TYPES)],
            'is_required' => ['boolean'],
            'min_select' => ['nullable', 'integer', 'min:0'],
            'max_select' => ['nullable', 'integer', 'min:0'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ];
    }
}
