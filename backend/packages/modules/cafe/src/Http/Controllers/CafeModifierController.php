<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Cafe\Http\Resources\CafeModifierResource;
use Ibiz\Modules\Cafe\Models\CafeModifier;
use Ibiz\Modules\Cafe\Models\CafeModifierGroup;
use Illuminate\Validation\Rule;

class CafeModifierController extends ModuleCrudController
{
    protected string $model = CafeModifier::class;

    protected string $resource = CafeModifierResource::class;

    protected string $label = 'Cafe modifier';

    /** @var array<int, string> */
    protected array $searchable = ['name'];

    /** @var array<int, string> */
    protected array $orderBy = ['sort_order', 'name'];

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'modifier_group_id' => ['required', 'integer', Rule::exists(CafeModifierGroup::class, 'id')],
            'name' => ['required', 'string', 'max:255'],
            'price_delta_minor' => ['required', 'integer'],
            'is_default' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ];
    }
}
