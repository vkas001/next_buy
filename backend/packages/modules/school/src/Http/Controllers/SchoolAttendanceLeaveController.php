<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\School\Http\Resources\SchoolAttendanceLeaveRequestResource;
use Ibiz\Modules\School\Models\SchoolAttendanceLeaveRequest;
use Ibiz\Modules\School\Models\SchoolStudent;
use Ibiz\Modules\School\Services\SchoolAttendanceLeaveService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Student leave/excuse requests with an optional multi-level approval chain.
 */
class SchoolAttendanceLeaveController extends Controller
{
    public function __construct(private readonly SchoolAttendanceLeaveService $service) {}

    public function index(Request $request): JsonResponse
    {
        $query = SchoolAttendanceLeaveRequest::query()->with(['student', 'approvals']);

        if ($request->filled('student_id')) {
            $query->where('student_id', (int) $request->input('student_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        $query->orderByDesc('from_date');

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return response()->json([
            'success' => true,
            'data' => SchoolAttendanceLeaveRequestResource::collection($query->paginate($perPage))->resolve(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'student_id' => ['required', 'integer', Rule::exists(SchoolStudent::class, 'id')],
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'reason' => ['nullable', 'string', 'max:255'],
            'approver_employee_ids' => ['nullable', 'array'],
            'approver_employee_ids.*' => ['nullable', 'integer'],
        ]);

        $request = $this->service->create(
            $validated,
            $validated['approver_employee_ids'] ?? [],
        );

        return response()->json([
            'success' => true,
            'message' => 'Leave request submitted',
            'data' => (new SchoolAttendanceLeaveRequestResource($request))->resolve(),
        ], 201);
    }

    public function decide(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in([
                SchoolAttendanceLeaveRequest::STATUS_APPROVED,
                SchoolAttendanceLeaveRequest::STATUS_REJECTED,
            ])],
        ]);

        $leaveRequest = SchoolAttendanceLeaveRequest::query()->findOrFail($id);

        $result = $this->service->decide($leaveRequest, $validated['decision'], $request->user()?->id);

        return response()->json([
            'success' => true,
            'message' => 'Leave request '.$result->status,
            'data' => (new SchoolAttendanceLeaveRequestResource($result))->resolve(),
        ]);
    }
}
