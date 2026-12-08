<?php

declare(strict_types=1);

namespace Ibiz\Modules\Kds\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Kds\Http\Resources\KdsTicketResource;
use Ibiz\Modules\Kds\Models\KdsStation;
use Ibiz\Modules\Kds\Models\KdsTicket;
use Ibiz\Modules\Kds\Models\KdsTicketItem;
use Ibiz\Modules\Kds\Services\KdsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Company-tier KDS board: fire a ticket, list/filter the board by station and
 * status, and advance ticket/line status. Lifecycle + timers live in
 * KdsService.
 */
class KdsTicketController extends Controller
{
    public function __construct(private readonly KdsService $service) {}

    public function index(Request $request): JsonResponse
    {
        $query = KdsTicket::query()->with(['station', 'items']);

        if ($request->filled('station_id')) {
            $query->where('station_id', (int) $request->input('station_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('source_type')) {
            $query->where('source_type', (string) $request->input('source_type'));
        }

        if ($request->filled('source_id')) {
            $query->where('source_id', (int) $request->input('source_id'));
        }

        if ($request->boolean('open')) {
            $query->where('status', '!=', KdsTicket::STATUS_SERVED);
        }

        $query->orderBy('fired_at')->orderBy('id');

        $perPage = min(200, max(1, (int) $request->input('per_page', 50)));

        return response()->json([
            'success' => true,
            'data' => KdsTicketResource::collection($query->paginate($perPage))->resolve(),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $ticket = KdsTicket::query()->with(['station', 'items'])->findOrFail($id);

        return response()->json(['success' => true, 'data' => (new KdsTicketResource($ticket))->resolve()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'station_id' => ['required', 'integer', Rule::exists(KdsStation::class, 'id')],
            'source_type' => ['nullable', 'string', 'max:60'],
            'source_id' => ['nullable', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.name' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['nullable', 'numeric', 'gt:0'],
            'items.*.note' => ['nullable', 'string', 'max:500'],
        ]);

        $ticket = $this->service->fire($validated);

        return response()->json([
            'success' => true,
            'message' => 'Ticket fired successfully',
            'data' => (new KdsTicketResource($ticket))->resolve(),
        ], 201);
    }

    public function transition(Request $request, string $id): JsonResponse
    {
        $ticket = KdsTicket::query()->findOrFail($id);

        $validated = $request->validate([
            'status' => ['required', Rule::in(KdsTicket::STATUSES)],
        ]);

        $ticket = $this->service->transition($ticket, $validated['status']);

        return response()->json([
            'success' => true,
            'message' => 'Ticket status updated successfully',
            'data' => (new KdsTicketResource($ticket))->resolve(),
        ]);
    }

    public function itemStatus(Request $request, string $id, string $itemId): JsonResponse
    {
        $ticket = KdsTicket::query()->findOrFail($id);

        $validated = $request->validate([
            'status' => ['required', Rule::in(KdsTicketItem::STATUSES)],
        ]);

        $ticket = $this->service->updateItemStatus($ticket, (int) $itemId, $validated['status']);

        return response()->json([
            'success' => true,
            'message' => 'Ticket item status updated successfully',
            'data' => (new KdsTicketResource($ticket))->resolve(),
        ]);
    }
}
