<?php

declare(strict_types=1);

namespace Ibiz\Modules\Learning\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Learning\Http\Resources\EnrollmentResource;
use Ibiz\Modules\Learning\Models\LearnCourse;
use Ibiz\Modules\Learning\Models\LearnEnrollment;
use Ibiz\Modules\Learning\Services\LearningService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EnrollmentController extends ModuleCrudController
{
    protected string $model = LearnEnrollment::class;

    protected string $resource = EnrollmentResource::class;

    protected string $label = 'Enrollment';

    /** @var array<int, string> */
    protected array $searchable = [];

    /** @var array<int, string> */
    protected array $orderBy = ['id'];

    protected bool $supportsActiveFilter = true;

    public function __construct(private readonly LearningService $service) {}

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('course_id')) {
            $query->where('course_id', (int) $request->input('course_id'));
        }

        if ($request->filled('hrm_employee_id')) {
            $query->where('hrm_employee_id', (int) $request->input('hrm_employee_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }
    }

    /**
     * Advance an enrollment's progress; 100 flips it to completed.
     */
    public function progress(Request $request, string $id): JsonResponse
    {
        $enrollment = LearnEnrollment::query()->findOrFail($id);

        $validated = $request->validate([
            'progress_percent' => ['required', 'integer', 'min:0', 'max:100'],
        ]);

        $enrollment = $this->service->updateProgress($enrollment, (int) $validated['progress_percent']);

        return $this->respond($enrollment, 200, 'Enrollment progress updated');
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'course_id' => ['required', 'integer', Rule::exists(LearnCourse::class, 'id')],
            'hrm_employee_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in(LearnEnrollment::STATUSES)],
            'progress_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'enrolled_on' => ['nullable', 'date'],
            'is_active' => ['boolean'],
        ];
    }
}
