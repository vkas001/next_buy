<?php

declare(strict_types=1);

namespace Ibiz\Modules\Learning\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Learning\Http\Resources\AssessmentResource;
use Ibiz\Modules\Learning\Http\Resources\CertificationResource;
use Ibiz\Modules\Learning\Models\LearnAssessment;
use Ibiz\Modules\Learning\Models\LearnCertification;
use Ibiz\Modules\Learning\Models\LearnCourse;
use Ibiz\Modules\Learning\Models\LearnEnrollment;
use Ibiz\Modules\Learning\Services\LearningService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AssessmentController extends ModuleCrudController
{
    protected string $model = LearnAssessment::class;

    protected string $resource = AssessmentResource::class;

    protected string $label = 'Assessment';

    /** @var array<int, string> */
    protected array $searchable = ['title'];

    /** @var array<int, string> */
    protected array $orderBy = ['id'];

    protected bool $supportsActiveFilter = true;

    public function __construct(private readonly LearningService $service) {}

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('course_id')) {
            $query->where('course_id', (int) $request->input('course_id'));
        }

        if ($request->filled('enrollment_id')) {
            $query->where('enrollment_id', (int) $request->input('enrollment_id'));
        }

        if ($request->filled('hrm_employee_id')) {
            $query->where('hrm_employee_id', (int) $request->input('hrm_employee_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }
    }

    /**
     * Record a quiz result; a pass auto-issues a certification.
     */
    public function result(Request $request, string $id): JsonResponse
    {
        $assessment = LearnAssessment::query()->findOrFail($id);

        $validated = $request->validate([
            'score' => ['required', 'integer', 'min:0'],
        ]);

        ['assessment' => $assessment, 'certification' => $certification] = $this->service
            ->recordResult($assessment, (int) $validated['score']);

        return response()->json(array_filter([
            'success' => true,
            'message' => 'Assessment result recorded',
            'data' => (new AssessmentResource($assessment))->resolve(),
            'certification' => $certification ? (new CertificationResource($certification))->resolve() : null,
        ], fn (mixed $value): bool => $value !== null));
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'course_id' => ['nullable', 'integer', Rule::exists(LearnCourse::class, 'id')],
            'enrollment_id' => ['nullable', 'integer', Rule::exists(LearnEnrollment::class, 'id')],
            'hrm_employee_id' => ['nullable', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:255'],
            'max_score' => ['required', 'integer', 'min:1'],
            'passing_score' => ['required', 'integer', 'min:0'],
            'score' => ['nullable', 'integer', 'min:0'],
            'attempt_no' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in(LearnAssessment::STATUSES)],
            'taken_at' => ['nullable', 'date'],
            'certification_id' => ['nullable', 'integer', Rule::exists(LearnCertification::class, 'id')],
            'is_active' => ['boolean'],
        ];
    }
}
