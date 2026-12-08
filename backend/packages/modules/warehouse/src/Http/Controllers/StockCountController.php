<?php

declare(strict_types=1);

namespace Ibiz\Modules\Warehouse\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Warehouse\Http\Resources\StockCountLineResource;
use Ibiz\Modules\Warehouse\Http\Resources\StockCountResource;
use Ibiz\Modules\Warehouse\Models\ShrinkageReason;
use Ibiz\Modules\Warehouse\Models\StockCount;
use Ibiz\Modules\Warehouse\Services\WarehouseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Cycle counting (design §6 + §15 additions #3): create a count (optionally ABC
 * scoped / blind), record counted lines, then approve — approval posts the
 * variance through StockMovementService. The ABC classification endpoint sizes
 * the counts.
 */
class StockCountController extends Controller
{
    public function __construct(private readonly WarehouseService $service) {}

    public function index(Request $request): JsonResponse
    {
        $query = StockCount::query()->with('lines');

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('branch_id')) {
            $query->where('branch_id', (int) $request->input('branch_id'));
        }

        if ($request->filled('abc_class')) {
            $query->where('abc_class', (string) $request->input('abc_class'));
        }

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return response()->json([
            'success' => true,
            'data' => StockCountResource::collection($query->orderByDesc('id')->paginate($perPage))->resolve(),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $count = StockCount::query()->with('lines')->findOrFail($id);

        return response()->json(['success' => true, 'data' => (new StockCountResource($count))->resolve()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'location_id' => ['nullable', 'integer', 'min:1'],
            'abc_class' => ['nullable', Rule::in(StockCount::ABC_CLASSES)],
            'blind' => ['boolean'],
            'count_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'items' => ['nullable', 'array'],
            'items.*.item_id' => ['required', 'integer', 'min:1'],
            'items.*.item_variant_id' => ['nullable', 'integer', 'min:1'],
            'items.*.item_unit_id' => ['nullable', 'integer', 'min:1'],
            'items.*.location_id' => ['nullable', 'integer', 'min:1'],
            'items.*.expected_quantity' => ['nullable', 'numeric'],
        ]);

        $count = $this->service->createStockCount($validated, $this->userId());

        return response()->json([
            'success' => true,
            'message' => 'Stock count created',
            'data' => (new StockCountResource($count))->resolve(),
        ], 201);
    }

    public function recordLine(Request $request, string $id): JsonResponse
    {
        $count = StockCount::query()->findOrFail($id);

        $validated = $request->validate([
            'item_id' => ['required', 'integer', Rule::exists(Item::class, 'id')],
            'item_variant_id' => ['nullable', 'integer', 'min:1'],
            'item_unit_id' => ['nullable', 'integer', 'min:1'],
            'location_id' => ['nullable', 'integer', 'min:1'],
            'counted_quantity' => ['required', 'numeric', 'min:0'],
            'reason_id' => ['nullable', 'integer', Rule::exists(ShrinkageReason::class, 'id')],
            'notes' => ['nullable', 'string'],
        ]);

        $line = $this->service->recordCountLine($count, $validated);
        $line->setAttribute('reveal_expected', ! $count->blind);

        return response()->json([
            'success' => true,
            'message' => 'Count line recorded',
            'data' => (new StockCountLineResource($line))->resolve(),
        ], 201);
    }

    public function approve(string $id): JsonResponse
    {
        $count = $this->service->approveStockCount(StockCount::query()->findOrFail($id), $this->userId());

        return response()->json([
            'success' => true,
            'message' => 'Stock count approved',
            'data' => (new StockCountResource($count))->resolve(),
        ]);
    }

    public function reject(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'rejected_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $count = $this->service->rejectStockCount(StockCount::query()->findOrFail($id), $validated['rejected_reason'] ?? null);

        return response()->json([
            'success' => true,
            'message' => 'Stock count rejected',
            'data' => (new StockCountResource($count))->resolve(),
        ]);
    }

    public function abc(Request $request): JsonResponse
    {
        $branchId = $request->filled('branch_id') ? (int) $request->input('branch_id') : null;

        return response()->json([
            'success' => true,
            'data' => $this->service->abcClassification($branchId),
        ]);
    }

    private function userId(): ?int
    {
        $id = Auth::guard('api')->id() ?? Auth::id();

        return $id !== null ? (int) $id : null;
    }
}
