<?php

declare(strict_types=1);

namespace Ibiz\Modules\Resources\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Resources\Http\Resources\ResourceAllocationResource;
use Ibiz\Modules\Resources\Models\Resource;
use Ibiz\Modules\Resources\Models\ResourceAllocation;
use Ibiz\Modules\Resources\Services\ResourceAllocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Company-tier allocations: list/show, book (store) and release. The capacity
 * and double-booking guards live in ResourceAllocationService.
 */
class ResourceAllocationController extends Controller
{
    public function __construct(private readonly ResourceAllocationService $service) {}

    public function index(Request $request): JsonResponse
    {
        $query = ResourceAllocation::query()->with('resource');

        if ($request->filled('resource_id')) {
            $query->where('resource_id', (int) $request->input('resource_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('subject_type')) {
            $query->where('subject_type', (string) $request->input('subject_type'));
        }

        if ($request->filled('subject_id')) {
            $query->where('subject_id', (string) $request->input('subject_id'));
        }

        $query->orderByDesc('allocated_on');

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return response()->json([
            'success' => true,
            'data' => ResourceAllocationResource::collection($query->paginate($perPage))->resolve(),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $allocation = ResourceAllocation::query()->with('resource')->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => (new ResourceAllocationResource($allocation))->resolve(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'resource_id' => ['required', 'integer', Rule::exists(Resource::class, 'id')],
            'subject_type' => ['nullable', 'string', 'max:100'],
            'subject_id' => ['nullable', 'string', 'max:100'],
            'allocated_on' => ['nullable', 'date'],
            'released_on' => ['nullable', 'date', 'after:allocated_on'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $allocation = $this->service->allocate($validated);
        $allocation->load('resource');

        return response()->json([
            'success' => true,
            'message' => 'Resource allocated successfully',
            'data' => (new ResourceAllocationResource($allocation))->resolve(),
        ], 201);
    }

    public function release(Request $request, string $id): JsonResponse
    {
        $allocation = ResourceAllocation::query()->findOrFail($id);

        $validated = $request->validate([
            'released_on' => ['nullable', 'date'],
        ]);

        $allocation = $this->service->release($allocation, $validated['released_on'] ?? null);
        $allocation->load('resource');

        return response()->json([
            'success' => true,
            'message' => 'Resource allocation released successfully',
            'data' => (new ResourceAllocationResource($allocation))->resolve(),
        ]);
    }
}
