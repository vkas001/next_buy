<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\School\Http\Resources\SchoolHostelAllocationResource;
use Ibiz\Modules\School\Models\SchoolHostelAllocation;
use Ibiz\Modules\School\Models\SchoolHostelRoom;
use Ibiz\Modules\School\Models\SchoolStudent;
use Ibiz\Modules\School\Services\SchoolHostelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Hostel bed allocation: allocate (capacity-guarded, increments the room's
 * occupied counter) and vacate (releases the bed).
 */
class SchoolHostelAllocationController extends Controller
{
    public function __construct(private readonly SchoolHostelService $service) {}

    public function index(Request $request): JsonResponse
    {
        $query = SchoolHostelAllocation::query()->with(['student', 'room']);

        if ($request->filled('student_id')) {
            $query->where('student_id', (int) $request->input('student_id'));
        }

        if ($request->filled('room_id')) {
            $query->where('room_id', (int) $request->input('room_id'));
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $query->orderByDesc('id');
        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return response()->json([
            'success' => true,
            'data' => SchoolHostelAllocationResource::collection($query->paginate($perPage))->resolve(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'student_id' => ['required', 'integer', Rule::exists(SchoolStudent::class, 'id')],
            'room_id' => ['required', 'integer', Rule::exists(SchoolHostelRoom::class, 'id')],
            'allocated_on' => ['nullable', 'date'],
        ]);

        $allocation = $this->service->allocate(
            (int) $validated['student_id'],
            (int) $validated['room_id'],
            $validated['allocated_on'] ?? null,
        );

        return response()->json([
            'success' => true,
            'message' => 'Hostel bed allocated successfully',
            'data' => (new SchoolHostelAllocationResource($allocation))->resolve(),
        ], 201);
    }

    public function vacate(Request $request, string $id): JsonResponse
    {
        $allocation = SchoolHostelAllocation::query()->findOrFail($id);

        $validated = $request->validate([
            'vacated_on' => ['nullable', 'date'],
        ]);

        $allocation = $this->service->vacate($allocation, $validated['vacated_on'] ?? null);

        return response()->json([
            'success' => true,
            'message' => 'Hostel bed vacated successfully',
            'data' => (new SchoolHostelAllocationResource($allocation))->resolve(),
        ]);
    }
}
