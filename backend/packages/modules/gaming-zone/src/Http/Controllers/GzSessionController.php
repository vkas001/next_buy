<?php

declare(strict_types=1);

namespace Ibiz\Modules\GamingZone\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\GamingZone\Http\Resources\GzSessionResource;
use Ibiz\Modules\GamingZone\Models\GzMember;
use Ibiz\Modules\GamingZone\Models\GzSession;
use Ibiz\Modules\GamingZone\Models\GzStation;
use Ibiz\Modules\GamingZone\Services\GamingZoneService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Company-tier gaming sessions: start, list/show, end and cancel. The billing
 * math and station lifecycle live in GamingZoneService.
 */
class GzSessionController extends Controller
{
    public function __construct(private readonly GamingZoneService $service) {}

    public function index(Request $request): JsonResponse
    {
        $query = GzSession::query()->with(['station', 'member']);

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('station_id')) {
            $query->where('station_id', (int) $request->input('station_id'));
        }

        if ($request->filled('member_id')) {
            $query->where('member_id', (int) $request->input('member_id'));
        }

        if ($request->boolean('active')) {
            $query->where('status', GzSession::STATUS_ACTIVE);
        }

        $query->orderByDesc('started_at');

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return response()->json([
            'success' => true,
            'data' => GzSessionResource::collection($query->paginate($perPage))->resolve(),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $session = GzSession::query()->with(['station', 'member'])->findOrFail($id);

        return response()->json(['success' => true, 'data' => (new GzSessionResource($session))->resolve()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'station_id' => ['required', 'integer', Rule::exists(GzStation::class, 'id')],
            'member_id' => ['nullable', 'integer', Rule::exists(GzMember::class, 'id')],
            'rate_per_hour_minor' => ['nullable', 'integer', 'min:0'],
            'started_at' => ['nullable', 'date'],
        ]);

        $session = $this->service->startSession($validated);
        $session->load(['station', 'member']);

        return response()->json([
            'success' => true,
            'message' => 'Session started successfully',
            'data' => (new GzSessionResource($session))->resolve(),
        ], 201);
    }

    public function end(Request $request, string $id): JsonResponse
    {
        $session = GzSession::query()->findOrFail($id);

        $validated = $request->validate([
            'ended_at' => ['nullable', 'date'],
        ]);

        $session = $this->service->endSession($session, $validated['ended_at'] ?? null);
        $session->load(['station', 'member']);

        return response()->json([
            'success' => true,
            'message' => 'Session ended successfully',
            'data' => (new GzSessionResource($session))->resolve(),
        ]);
    }

    public function cancel(string $id): JsonResponse
    {
        $session = GzSession::query()->findOrFail($id);
        $session = $this->service->cancelSession($session);
        $session->load(['station', 'member']);

        return response()->json([
            'success' => true,
            'message' => 'Session cancelled successfully',
            'data' => (new GzSessionResource($session))->resolve(),
        ]);
    }
}
