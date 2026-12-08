<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\School\Http\Resources\SchoolAttendanceResource;
use Ibiz\Modules\School\Models\SchoolAttendance;
use Ibiz\Modules\School\Models\SchoolSection;
use Ibiz\Modules\School\Models\SchoolStudent;
use Ibiz\Modules\School\Services\SchoolAttendanceService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Student attendance (company tier). Single capture and bulk roster marking;
 * both are idempotent per (student_id, date).
 */
class SchoolAttendanceController extends Controller
{
    public function __construct(private readonly SchoolAttendanceService $service) {}

    public function index(Request $request): JsonResponse
    {
        $query = SchoolAttendance::query();

        if ($request->filled('student_id')) {
            $query->where('student_id', (int) $request->input('student_id'));
        }

        if ($request->filled('section_id')) {
            $query->where('section_id', (int) $request->input('section_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('date')) {
            $query->where('date', (string) $request->input('date'));
        } else {
            $query->when($request->filled('from'), fn (Builder $q) => $q->where('date', '>=', (string) $request->input('from')));
            $query->when($request->filled('to'), fn (Builder $q) => $q->where('date', '<=', (string) $request->input('to')));
        }

        $query->orderByDesc('date')->orderBy('student_id');

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return response()->json([
            'success' => true,
            'data' => SchoolAttendanceResource::collection($query->paginate($perPage))->resolve(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate($this->rules());
        $validated['entered_by'] = $request->user()?->id;

        $attendance = $this->service->record($validated);

        return response()->json([
            'success' => true,
            'message' => 'Attendance recorded successfully',
            'data' => (new SchoolAttendanceResource($attendance))->resolve(),
        ], 201);
    }

    /**
     * Mark a section roster for a date: `POST attendance/bulk`.
     */
    public function bulk(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date' => ['required', 'date'],
            'section_id' => ['nullable', 'integer', Rule::exists(SchoolSection::class, 'id')],
            'records' => ['required', 'array', 'min:1'],
            'records.*.student_id' => ['required', 'integer', Rule::exists(SchoolStudent::class, 'id')],
            'records.*.status' => ['required', Rule::in(SchoolAttendance::STATUSES)],
            'records.*.remarks' => ['nullable', 'string', 'max:255'],
        ]);

        $result = $this->service->markSection(
            (string) $validated['date'],
            isset($validated['section_id']) ? (int) $validated['section_id'] : null,
            $validated['records'],
            $request->user()?->id,
        );

        return response()->json([
            'success' => true,
            'message' => 'Attendance marked successfully',
            'data' => $result,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        return [
            'student_id' => ['required', 'integer', Rule::exists(SchoolStudent::class, 'id')],
            'section_id' => ['nullable', 'integer', Rule::exists(SchoolSection::class, 'id')],
            'date' => ['required', 'date'],
            'status' => ['required', Rule::in(SchoolAttendance::STATUSES)],
            'remarks' => ['nullable', 'string', 'max:255'],
        ];
    }
}
