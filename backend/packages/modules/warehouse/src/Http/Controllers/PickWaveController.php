<?php

declare(strict_types=1);

namespace Ibiz\Modules\Warehouse\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Warehouse\Http\Resources\PickTaskResource;
use Ibiz\Modules\Warehouse\Http\Resources\PickWaveResource;
use Ibiz\Modules\Warehouse\Models\PickTask;
use Ibiz\Modules\Warehouse\Models\PickWave;
use Ibiz\Modules\Warehouse\Services\WarehouseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Pick-wave lifecycle: create a wave (from reservations or explicit lines),
 * release it, pick tasks and complete/cancel. Picking is stock-neutral — the
 * ledger changes later when the source document posts.
 */
class PickWaveController extends Controller
{
    public function __construct(private readonly WarehouseService $service) {}

    public function index(Request $request): JsonResponse
    {
        $query = PickWave::query()->with('tasks');

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('branch_id')) {
            $query->where('branch_id', (int) $request->input('branch_id'));
        }

        if ($request->filled('strategy')) {
            $query->where('strategy', (string) $request->input('strategy'));
        }

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return response()->json([
            'success' => true,
            'data' => PickWaveResource::collection($query->orderByDesc('id')->paginate($perPage))->resolve(),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $wave = PickWave::query()->with('tasks')->findOrFail($id);

        return response()->json(['success' => true, 'data' => (new PickWaveResource($wave))->resolve()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'location_id' => ['nullable', 'integer', 'min:1'],
            'strategy' => ['nullable', Rule::in(PickWave::STRATEGIES)],
            'notes' => ['nullable', 'string'],
            'reference_type' => ['nullable', 'string', 'max:50'],
            'reference_id' => ['nullable', 'integer', 'min:1'],
            'lines' => ['nullable', 'array'],
            'lines.*.item_id' => ['required', 'integer', 'min:1'],
            'lines.*.item_variant_id' => ['nullable', 'integer', 'min:1'],
            'lines.*.item_unit_id' => ['nullable', 'integer', 'min:1'],
            'lines.*.from_location_id' => ['nullable', 'integer', 'min:1'],
            'lines.*.quantity' => ['required', 'numeric', 'min:0.001'],
        ]);

        $wave = $this->service->createWave($validated, $this->userId());

        return response()->json([
            'success' => true,
            'message' => 'Pick wave created',
            'data' => (new PickWaveResource($wave))->resolve(),
        ], 201);
    }

    public function release(string $id): JsonResponse
    {
        $wave = $this->service->releaseWave(PickWave::query()->findOrFail($id));

        return response()->json([
            'success' => true,
            'message' => 'Pick wave released',
            'data' => (new PickWaveResource($wave))->resolve(),
        ]);
    }

    public function complete(string $id): JsonResponse
    {
        $wave = $this->service->completeWave(PickWave::query()->findOrFail($id));

        return response()->json([
            'success' => true,
            'message' => 'Pick wave completed',
            'data' => (new PickWaveResource($wave))->resolve(),
        ]);
    }

    public function cancel(string $id): JsonResponse
    {
        $wave = $this->service->cancelWave(PickWave::query()->findOrFail($id));

        return response()->json([
            'success' => true,
            'message' => 'Pick wave cancelled',
            'data' => (new PickWaveResource($wave))->resolve(),
        ]);
    }

    public function pickTask(Request $request, string $id): JsonResponse
    {
        $task = PickTask::query()->findOrFail($id);

        $validated = $request->validate([
            'picked_quantity' => ['required', 'numeric', 'min:0'],
        ]);

        $task = $this->service->pickTask($task, (float) $validated['picked_quantity'], $this->userId());

        return response()->json([
            'success' => true,
            'message' => 'Pick recorded',
            'data' => (new PickTaskResource($task))->resolve(),
        ]);
    }

    private function userId(): ?int
    {
        $id = Auth::guard('api')->id() ?? Auth::id();

        return $id !== null ? (int) $id : null;
    }
}
