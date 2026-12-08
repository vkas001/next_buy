<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\School\Http\Resources\SchoolExamMarkResource;
use Ibiz\Modules\School\Http\Resources\SchoolExamSubjectResource;
use Ibiz\Modules\School\Models\SchoolExamMark;
use Ibiz\Modules\School\Models\SchoolExamSubject;
use Ibiz\Modules\School\Models\SchoolStudent;
use Ibiz\Modules\School\Services\SchoolExamService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Exam marks: the results roster for an exam subject, and the bulk record path.
 */
class SchoolExamMarkController extends Controller
{
    public function __construct(private readonly SchoolExamService $service) {}

    public function results(string $examSubjectId): JsonResponse
    {
        $examSubject = SchoolExamSubject::query()->with('subject')->findOrFail($examSubjectId);

        $marks = SchoolExamMark::query()
            ->with(['student', 'examSubject'])
            ->where('exam_subject_id', $examSubject->id)
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'exam_subject' => (new SchoolExamSubjectResource($examSubject))->resolve(),
                'marks' => SchoolExamMarkResource::collection($marks)->resolve(),
            ],
        ]);
    }

    public function record(Request $request, string $examSubjectId): JsonResponse
    {
        $examSubject = SchoolExamSubject::query()->findOrFail($examSubjectId);

        $validated = $request->validate([
            'records' => ['required', 'array', 'min:1'],
            'records.*.student_id' => ['required', 'integer', Rule::exists(SchoolStudent::class, 'id')],
            'records.*.marks' => ['nullable', 'numeric', 'min:0'],
            'records.*.is_absent' => ['boolean'],
            'records.*.remarks' => ['nullable', 'string', 'max:255'],
        ]);

        $result = $this->service->recordMarks($examSubject, $validated['records'], auth()->id());

        return response()->json([
            'success' => true,
            'message' => 'Marks recorded',
            'data' => $result,
        ]);
    }
}
