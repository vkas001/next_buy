<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Cafe\Http\Resources\CafeKdsTicketResource;
use Ibiz\Modules\Cafe\Models\CafeTicket;
use Ibiz\Modules\Cafe\Services\CafeKdsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Kitchen / bar display (KDS/BDS): the live ticket board and status advance.
 */
class CafeKdsController extends Controller
{
    public function __construct(private readonly CafeKdsService $service) {}

    public function tickets(Request $request): JsonResponse
    {
        $query = CafeTicket::query()->with(['items', 'station', 'order']);

        if ($request->filled('station_id')) {
            $query->where('station_id', (int) $request->input('station_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        } elseif (! $request->boolean('include_served', false)) {
            $query->where('status', '!=', CafeTicket::STATUS_SERVED);
        }

        $query->orderBy('fired_at');

        $perPage = min(200, max(1, (int) $request->input('per_page', 50)));

        return response()->json([
            'success' => true,
            'data' => CafeKdsTicketResource::collection($query->paginate($perPage))->resolve(),
        ]);
    }

    public function advance(Request $request, string $id): JsonResponse
    {
        $ticket = CafeTicket::query()->findOrFail($id);

        $validated = $request->validate([
            'status' => ['required', Rule::in(CafeTicket::STATUSES)],
        ]);

        $ticket = $this->service->advance($ticket, (string) $validated['status']);

        return response()->json([
            'success' => true,
            'message' => 'Ticket status updated successfully',
            'data' => (new CafeKdsTicketResource($ticket))->resolve(),
        ]);
    }
}
