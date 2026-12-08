<?php

declare(strict_types=1);

namespace Ibiz\Modules\Warehouse\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Item\ItemVariant;
use Ibiz\Modules\Warehouse\Http\Resources\CrossDockRecordResource;
use Ibiz\Modules\Warehouse\Models\CrossDockRecord;
use Ibiz\Modules\Warehouse\Models\WarehouseLocation;
use Ibiz\Modules\Warehouse\Services\WarehouseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

class CrossDockController extends ModuleCrudController
{
    protected string $model = CrossDockRecord::class;

    protected string $resource = CrossDockRecordResource::class;

    protected string $label = 'Cross-dock record';

    /** @var array<int, string> */
    protected array $searchable = [];

    /** @var array<int, string> */
    protected array $orderBy = ['id'];

    protected bool $supportsActiveFilter = false;

    public function __construct(private readonly WarehouseService $service) {}

    public function complete(string $id): JsonResponse
    {
        $record = CrossDockRecord::query()->findOrFail($id);
        $record = $this->service->completeCrossDock($record);

        return response()->json([
            'success' => true,
            'message' => 'Cross-dock record completed',
            'data' => (new CrossDockRecordResource($record))->resolve(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'item_id' => ['required', 'integer', Rule::exists(Item::class, 'id')],
            'item_variant_id' => ['nullable', 'integer', Rule::exists(ItemVariant::class, 'id')],
            'item_unit_id' => ['nullable', 'integer', Rule::exists(ItemUnit::class, 'id')],
            'inbound_location_id' => ['nullable', 'integer', Rule::exists(WarehouseLocation::class, 'id')],
            'outbound_location_id' => ['nullable', 'integer', Rule::exists(WarehouseLocation::class, 'id')],
            'quantity' => ['required', 'numeric', 'min:0.001'],
            'inbound_reference_type' => ['nullable', 'string', 'max:50'],
            'inbound_reference_id' => ['nullable', 'integer', 'min:1'],
            'outbound_reference_type' => ['nullable', 'string', 'max:50'],
            'outbound_reference_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in(CrossDockRecord::STATUSES)],
            'notes' => ['nullable', 'string'],
        ];
    }
}
