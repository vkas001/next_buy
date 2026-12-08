<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Cafe\Http\Resources\CafeOrderLineResource;
use Ibiz\Modules\Cafe\Http\Resources\CafeOrderResource;
use Ibiz\Modules\Cafe\Models\CafeMenuItem;
use Ibiz\Modules\Cafe\Models\CafeOrder;
use Ibiz\Modules\Cafe\Models\CafeOrderLine;
use Ibiz\Modules\Cafe\Models\CafeTable;
use Ibiz\Modules\Cafe\Services\CafeService;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Masters\Models\PaymentMethod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Company-tier cafe orders: create an order, add/remove lines, and complete it.
 * Totals are recomputed server-side (CafeService).
 */
class CafeOrderController extends Controller
{
    public function __construct(private readonly CafeService $service) {}

    public function index(Request $request): JsonResponse
    {
        $query = CafeOrder::query()->with(['lines.modifiers']);

        if ($request->filled('table_id')) {
            $query->where('table_id', (int) $request->input('table_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('type')) {
            $query->where('type', (string) $request->input('type'));
        }

        $query->orderByDesc('id');

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return response()->json([
            'success' => true,
            'data' => CafeOrderResource::collection($query->paginate($perPage))->resolve(),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $order = CafeOrder::query()->with(['lines.modifiers'])->findOrFail($id);

        return response()->json(['success' => true, 'data' => (new CafeOrderResource($order))->resolve()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'table_id' => ['nullable', 'integer', Rule::exists(CafeTable::class, 'id')],
            'type' => ['nullable', Rule::in(CafeOrder::TYPES)],
        ]);

        $order = $this->service->createOrder($validated);
        $order->load('lines');

        return response()->json([
            'success' => true,
            'message' => 'Order created successfully',
            'data' => (new CafeOrderResource($order))->resolve(),
        ], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $order = CafeOrder::query()->findOrFail($id);

        if (! $order->isOpen()) {
            return response()->json(['success' => false, 'message' => 'A completed or cancelled order cannot be edited.'], 422);
        }

        $validated = $request->validate([
            'table_id' => ['sometimes', 'nullable', 'integer', Rule::exists(CafeTable::class, 'id')],
            'type' => ['sometimes', 'required', Rule::in(CafeOrder::TYPES)],
        ]);

        $order->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Order updated successfully',
            'data' => (new CafeOrderResource($order->refresh()->load('lines')))->resolve(),
        ]);
    }

    public function destroy(string $id): JsonResponse
    {
        $order = CafeOrder::query()->findOrFail($id);
        $order->delete();

        return response()->json(['success' => true, 'message' => 'Order deleted successfully']);
    }

    public function addLine(Request $request, string $id): JsonResponse
    {
        $order = CafeOrder::query()->findOrFail($id);

        $validated = $request->validate([
            'menu_item_id' => ['nullable', 'integer', Rule::exists(CafeMenuItem::class, 'id')],
            'modifiers' => ['nullable', 'array'],
            'modifiers.*' => ['integer'],
            'item_id' => ['nullable', 'integer', Rule::exists(Item::class, 'id')],
            'description' => ['nullable', 'string', 'max:255'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unit_price_minor' => ['required_without:menu_item_id', 'integer', 'min:0'],
        ]);

        $line = $this->service->addLine($order, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Order line added successfully',
            'data' => (new CafeOrderLineResource($line))->resolve(),
        ], 201);
    }

    public function removeLine(string $id, string $lineId): JsonResponse
    {
        $order = CafeOrder::query()->findOrFail($id);
        $line = CafeOrderLine::query()->where('order_id', $order->id)->findOrFail($lineId);

        $this->service->removeLine($order, $line);

        return response()->json(['success' => true, 'message' => 'Order line removed successfully']);
    }

    public function complete(Request $request, string $id): JsonResponse
    {
        $order = CafeOrder::query()->findOrFail($id);

        $validated = $request->validate([
            'tip_minor' => ['nullable', 'integer', 'min:0'],
            'tenders' => ['nullable', 'array'],
            'tenders.*.amount' => ['required_with:tenders', 'integer', 'min:1'],
            'tenders.*.tender_amount' => ['nullable', 'integer', 'min:0'],
            'tenders.*.payment_method_id' => ['nullable', 'integer', Rule::exists(PaymentMethod::class, 'id')],
            'tenders.*.payment_type' => ['nullable', 'string', 'max:30'],
            'tenders.*.reference_number' => ['nullable', 'string', 'max:100'],
        ]);

        $order = $this->service->completeOrder($order, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Order completed successfully',
            'data' => (new CafeOrderResource($order->load(['lines.modifiers'])))->resolve(),
        ]);
    }
}
