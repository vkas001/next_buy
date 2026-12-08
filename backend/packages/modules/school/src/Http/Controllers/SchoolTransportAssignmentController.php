<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\School\Http\Resources\SchoolTransportAssignmentResource;
use Ibiz\Modules\School\Models\SchoolStudent;
use Ibiz\Modules\School\Models\SchoolTransportAssignment;
use Ibiz\Modules\School\Models\SchoolTransportRoute;
use Ibiz\Modules\School\Models\SchoolTransportStop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Student transport assignment. A student rides a route once —
 * UNIQUE(student_id, route_id); a stop, when given, must belong to the route.
 */
class SchoolTransportAssignmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = SchoolTransportAssignment::query()->with(['student', 'route', 'stop']);

        if ($request->filled('student_id')) {
            $query->where('student_id', (int) $request->input('student_id'));
        }

        if ($request->filled('route_id')) {
            $query->where('route_id', (int) $request->input('route_id'));
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $query->orderByDesc('id');
        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return response()->json([
            'success' => true,
            'data' => SchoolTransportAssignmentResource::collection($query->paginate($perPage))->resolve(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'student_id' => ['required', 'integer', Rule::exists(SchoolStudent::class, 'id')],
            'route_id' => ['required', 'integer', Rule::exists(SchoolTransportRoute::class, 'id')],
            'stop_id' => ['nullable', 'integer', Rule::exists(SchoolTransportStop::class, 'id')],
            'is_active' => ['boolean'],
        ]);

        $routeId = (int) $validated['route_id'];
        $studentId = (int) $validated['student_id'];
        $stopId = isset($validated['stop_id']) ? (int) $validated['stop_id'] : null;

        $duplicate = SchoolTransportAssignment::query()
            ->where('student_id', $studentId)
            ->where('route_id', $routeId)
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages(['route_id' => ['The student is already assigned to this route.']]);
        }

        if ($stopId !== null) {
            $stopRouteId = SchoolTransportStop::query()->whereKey($stopId)->value('route_id');

            if ((int) $stopRouteId !== $routeId) {
                throw ValidationException::withMessages(['stop_id' => ['The selected stop does not belong to the route.']]);
            }
        }

        $assignment = SchoolTransportAssignment::query()->create([
            'student_id' => $studentId,
            'route_id' => $routeId,
            'stop_id' => $stopId,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Student assigned to transport route successfully',
            'data' => (new SchoolTransportAssignmentResource($assignment->load(['student', 'route', 'stop'])))->resolve(),
        ], 201);
    }

    /**
     * Unassign a student from a route.
     */
    public function destroy(string $id): JsonResponse
    {
        $assignment = SchoolTransportAssignment::query()->findOrFail($id);
        $assignment->delete();

        return response()->json([
            'success' => true,
            'message' => 'Transport assignment removed successfully',
        ]);
    }
}
