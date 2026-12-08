<?php

declare(strict_types=1);

namespace Ibiz\Modules\Manufacturing\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Manufacturing\Http\Requests\ProduceMfgProductionOrderRequest;
use Ibiz\Modules\Manufacturing\Http\Requests\StoreMfgProductionOrderRequest;
use Ibiz\Modules\Manufacturing\Http\Resources\MfgProductionOrderResource;
use Ibiz\Modules\Manufacturing\Models\MfgProductionOrder;
use Ibiz\Modules\Manufacturing\Services\ManufacturingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Company-tier production orders: list/create and the server-enforced
 * start → produce → complete / cancel lifecycle.
 */
class MfgProductionOrderController extends Controller
{
    public function __construct(private readonly ManufacturingService $service) {}

    public function index(Request $request): JsonResponse
    {
        $query = MfgProductionOrder::query()->with('bom');

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('bom_id')) {
            $query->where('bom_id', (int) $request->input('bom_id'));
        }

        $query->orderByDesc('id');

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return response()->json([
            'success' => true,
            'data' => MfgProductionOrderResource::collection($query->paginate($perPage))->resolve(),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $order = MfgProductionOrder::query()->with('bom.lines')->findOrFail($id);

        return response()->json(['success' => true, 'data' => (new MfgProductionOrderResource($order))->resolve()]);
    }

    public function store(StoreMfgProductionOrderRequest $request): JsonResponse
    {
        $order = $this->service->createProductionOrder($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Production order created successfully',
            'data' => (new MfgProductionOrderResource($order))->resolve(),
        ], 201);
    }

    public function start(string $id): JsonResponse
    {
        return $this->transition($id, MfgProductionOrder::STATUS_IN_PROGRESS);
    }

    public function complete(string $id): JsonResponse
    {
        return $this->transition($id, MfgProductionOrder::STATUS_COMPLETED);
    }

    public function cancel(string $id): JsonResponse
    {
        return $this->transition($id, MfgProductionOrder::STATUS_CANCELLED);
    }

    public function produce(ProduceMfgProductionOrderRequest $request, string $id): JsonResponse
    {
        $order = MfgProductionOrder::query()->findOrFail($id);
        $order = $this->service->recordProduction($order, $request->validated()['quantity']);

        return response()->json([
            'success' => true,
            'message' => 'Production recorded successfully',
            'data' => (new MfgProductionOrderResource($order->load('bom.lines')))->resolve(),
        ]);
    }

    private function transition(string $id, string $to): JsonResponse
    {
        $order = MfgProductionOrder::query()->findOrFail($id);
        $order = $this->service->transition($order, $to);

        return response()->json([
            'success' => true,
            'message' => 'Production order status updated',
            'data' => (new MfgProductionOrderResource($order->load('bom.lines')))->resolve(),
        ]);
    }
}
