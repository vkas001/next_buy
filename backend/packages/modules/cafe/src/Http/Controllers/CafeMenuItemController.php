<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Cafe\Http\Resources\CafeMenuItemResource;
use Ibiz\Modules\Cafe\Models\CafeMenuCategory;
use Ibiz\Modules\Cafe\Models\CafeMenuItem;
use Ibiz\Modules\Cafe\Models\CafeModifierGroup;
use Ibiz\Modules\Cafe\Models\CafeStation;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CafeMenuItemController extends ModuleCrudController
{
    protected string $model = CafeMenuItem::class;

    protected string $resource = CafeMenuItemResource::class;

    protected string $label = 'Cafe menu item';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'code'];

    /** @var array<int, string> */
    protected array $orderBy = ['sort_order', 'name'];

    /** @var array<int, string> */
    protected array $with = ['category', 'station', 'modifierGroups.modifiers'];

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'category_id' => ['nullable', 'integer', Rule::exists(CafeMenuCategory::class, 'id')],
            'station_id' => ['nullable', 'integer', Rule::exists(CafeStation::class, 'id')],
            'item_id' => ['nullable', 'integer', Rule::exists(Item::class, 'id')],
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:60', Rule::unique(CafeMenuItem::class, 'code')->ignore($id)],
            'description' => ['nullable', 'string', 'max:255'],
            'base_price_minor' => ['required', 'integer', 'min:0'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * Attach the modifier groups offered on this menu item.
     */
    public function syncModifierGroups(Request $request, string $id): JsonResponse
    {
        $item = CafeMenuItem::query()->findOrFail($id);

        $validated = $request->validate([
            'modifier_group_ids' => ['present', 'array'],
            'modifier_group_ids.*' => ['integer', Rule::exists(CafeModifierGroup::class, 'id')],
        ]);

        $item->modifierGroups()->sync($validated['modifier_group_ids']);
        $item->load($this->with);

        return response()->json([
            'success' => true,
            'message' => 'Modifier groups updated successfully',
            'data' => (new CafeMenuItemResource($item))->resolve(),
        ]);
    }
}
