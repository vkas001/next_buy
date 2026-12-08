<?php

declare(strict_types=1);

namespace Ibiz\Modules\Bar\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Bar\Http\Resources\BarOrderLineResource;
use Ibiz\Modules\Bar\Http\Resources\BarOrderResource;
use Ibiz\Modules\Bar\Models\BarOrder;
use Ibiz\Modules\Bar\Models\BarOrderLine;
use Ibiz\Modules\Bar\Models\BarTab;
use Ibiz\Modules\Bar\Services\BarService;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Company-tier bar orders: create an order on a tab, add/remove lines, and
 * complete it. Totals are recomputed server-side (BarService).
 */
class BarOrderController extends Controller
{
    public function __construct(private readonly BarService $service) {}

    public function index(Request $request): JsonResponse
    {
        $query = BarOrder::query()->with(['lines']);

        if ($request->filled('tab_id')) {
            $query->where('tab_id', (int) $request->input('tab_id'));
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
            'data' => BarOrderResource::collection($query->paginate($perPage))->resolve(),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $order = BarOrder::query()->with(['lines'])->findOrFail($id);

        return response()->json(['success' => true, 'data' => (new BarOrderResource($order))->resolve()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tab_id' => ['required', 'integer', Rule::exists(BarTab::class, 'id')],
            'type' => ['nullable', Rule::in(BarOrder::TYPES)],
            'terminal_id' => ['nullable', 'integer'],
        ]);

        $tab = BarTab::query()->findOrFail($validated['tab_id']);
        $order = $this->service->createOrder($tab, $validated);
        $order->load('lines');

        return response()->json([
            'success' => true,
            'message' => 'Order created successfully',
            'data' => (new BarOrderResource($order))->resolve(),
        ], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $order = BarOrder::query()->findOrFail($id);

        if (! $order->isOpen()) {
            return response()->json(['success' => false, 'message' => 'A completed or cancelled order cannot be edited.'], 422);
        }

        $validated = $request->validate([
            'type' => ['sometimes', 'required', Rule::in(BarOrder::TYPES)],
        ]);

        $order->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Order updated successfully',
            'data' => (new BarOrderResource($order->refresh()->load('lines')))->resolve(),
        ]);
    }

    public function destroy(string $id): JsonResponse
    {
        $order = BarOrder::query()->findOrFail($id);
        $order->delete();

        return response()->json(['success' => true, 'message' => 'Order deleted successfully']);
    }

    public function addLine(Request $request, string $id): JsonResponse
    {
        $order = BarOrder::query()->findOrFail($id);

        $validated = $request->validate([
            'item_id' => ['nullable', 'integer', Rule::exists(Item::class, 'id')],
            'description' => ['nullable', 'string', 'max:255'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unit_price_minor' => ['required', 'integer', 'min:0'],
        ]);

        $line = $this->service->addLine($order, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Order line added successfully',
            'data' => (new BarOrderLineResource($line))->resolve(),
        ], 201);
    }

    public function removeLine(string $id, string $lineId): JsonResponse
    {
        $order = BarOrder::query()->findOrFail($id);
        $line = BarOrderLine::query()->where('order_id', $order->id)->findOrFail($lineId);

        $this->service->removeLine($order, $line);

        return response()->json(['success' => true, 'message' => 'Order line removed successfully']);
    }

    public function complete(string $id): JsonResponse
    {
        $order = BarOrder::query()->findOrFail($id);
        $order = $this->service->completeOrder($order);

        return response()->json([
            'success' => true,
            'message' => 'Order completed successfully',
            'data' => (new BarOrderResource($order->load(['lines'])))->resolve(),
        ]);
    }
}
