<?php

declare(strict_types=1);

namespace Ibiz\Modules\Warehouse\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemGroup;
use Ibiz\Modules\Warehouse\Http\Resources\PutawayRuleResource;
use Ibiz\Modules\Warehouse\Http\Resources\WarehouseLocationResource;
use Ibiz\Modules\Warehouse\Models\PutawayRule;
use Ibiz\Modules\Warehouse\Models\WarehouseLocation;
use Ibiz\Modules\Warehouse\Services\WarehouseService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PutawayRuleController extends ModuleCrudController
{
    protected string $model = PutawayRule::class;

    protected string $resource = PutawayRuleResource::class;

    protected string $label = 'Putaway rule';

    /** @var array<int, string> */
    protected array $searchable = ['name'];

    /** @var array<int, string> */
    protected array $orderBy = ['priority', 'id'];

    protected bool $supportsActiveFilter = true;

    public function __construct(private readonly WarehouseService $service) {}

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('strategy')) {
            $query->where('strategy', (string) $request->input('strategy'));
        }

        if ($request->filled('item_id')) {
            $query->where('item_id', (int) $request->input('item_id'));
        }
    }

    /**
     * Resolve the directed putaway target for an incoming item.
     */
    public function resolve(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'item_id' => ['required', 'integer', Rule::exists(Item::class, 'id')],
            'item_group_id' => ['nullable', 'integer', Rule::exists(ItemGroup::class, 'id')],
            'branch_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $location = $this->service->resolvePutaway($validated);

        return response()->json([
            'success' => true,
            'data' => $location !== null ? (new WarehouseLocationResource($location))->resolve() : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'priority' => ['nullable', 'integer', 'min:0'],
            'item_id' => ['nullable', 'integer', Rule::exists(Item::class, 'id')],
            'item_group_id' => ['nullable', 'integer', Rule::exists(ItemGroup::class, 'id')],
            'to_location_id' => ['nullable', 'integer', Rule::exists(WarehouseLocation::class, 'id')],
            'strategy' => ['nullable', Rule::in(PutawayRule::STRATEGIES)],
            'is_active' => ['boolean'],
        ];
    }
}
