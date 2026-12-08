<?php

declare(strict_types=1);

namespace Ibiz\Modules\Logistics\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Logistics\Http\Resources\LogShipmentResource;
use Ibiz\Modules\Logistics\Models\LogCarrier;
use Ibiz\Modules\Logistics\Models\LogShipment;
use Ibiz\Modules\Logistics\Services\LogisticsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Company-tier shipments: list/show/create and the lifecycle transitions
 * (dispatch, tracking event, deliver, cancel). The status machine lives in
 * LogisticsService.
 */
class LogShipmentController extends Controller
{
    public function __construct(private readonly LogisticsService $service) {}

    public function index(Request $request): JsonResponse
    {
        $query = LogShipment::query()->with(['carrier']);

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('carrier_id')) {
            $query->where('carrier_id', (int) $request->input('carrier_id'));
        }

        if ($request->filled('search')) {
            $search = (string) $request->input('search');
            $query->where(function (Builder $q) use ($search): void {
                $q->where('shipment_no', 'like', "%{$search}%")
                    ->orWhere('consignee_name', 'like', "%{$search}%")
                    ->orWhere('destination', 'like', "%{$search}%");
            });
        }

        $query->orderByDesc('id');

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return response()->json([
            'success' => true,
            'data' => LogShipmentResource::collection($query->paginate($perPage))->resolve(),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $shipment = LogShipment::query()
            ->with(['carrier', 'events'])
            ->findOrFail($id);

        return response()->json(['success' => true, 'data' => (new LogShipmentResource($shipment))->resolve()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'shipper_party_profile_id' => ['nullable', 'integer'],
            'carrier_id' => ['nullable', 'integer', Rule::exists(LogCarrier::class, 'id')],
            'consignee_name' => ['required', 'string', 'max:255'],
            'origin' => ['required', 'string', 'max:255'],
            'destination' => ['required', 'string', 'max:255'],
            'freight_minor' => ['nullable', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $shipment = $this->service->createShipment($validated);
        $shipment->load('carrier');

        return response()->json([
            'success' => true,
            'message' => 'Shipment created successfully',
            'data' => (new LogShipmentResource($shipment))->resolve(),
        ], 201);
    }

    public function dispatch(string $id): JsonResponse
    {
        return $this->transitionResponse($id, LogShipment::STATUS_DISPATCHED, 'Shipment dispatched');
    }

    public function deliver(string $id): JsonResponse
    {
        return $this->transitionResponse($id, LogShipment::STATUS_DELIVERED, 'Shipment delivered');
    }

    public function cancel(string $id): JsonResponse
    {
        return $this->transitionResponse($id, LogShipment::STATUS_CANCELLED, 'Shipment cancelled');
    }

    public function addEvent(Request $request, string $id): JsonResponse
    {
        $shipment = LogShipment::query()->findOrFail($id);

        $validated = $request->validate([
            'status' => ['required', Rule::in(LogShipment::STATUSES)],
            'location' => ['nullable', 'string', 'max:255'],
            'occurred_at' => ['nullable', 'date'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        $shipment = $this->service->recordEvent($shipment, $validated);
        $shipment->load(['carrier', 'events']);

        return response()->json([
            'success' => true,
            'message' => 'Shipment event recorded',
            'data' => (new LogShipmentResource($shipment))->resolve(),
        ]);
    }

    private function transitionResponse(string $id, string $to, string $message): JsonResponse
    {
        $shipment = LogShipment::query()->findOrFail($id);
        $shipment = $this->service->transition($shipment, $to);
        $shipment->load(['carrier', 'events']);

        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => (new LogShipmentResource($shipment))->resolve(),
        ]);
    }
}
