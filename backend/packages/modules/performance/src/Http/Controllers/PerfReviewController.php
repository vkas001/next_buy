<?php

declare(strict_types=1);

namespace Ibiz\Modules\Performance\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Performance\Http\Resources\ReviewResource;
use Ibiz\Modules\Performance\Models\PerfReview;
use Ibiz\Modules\Performance\Models\PerfReviewCycle;
use Ibiz\Modules\Performance\Models\PerfReviewCycleParticipant;
use Ibiz\Modules\Performance\Services\PerformanceService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PerfReviewController extends ModuleCrudController
{
    public function __construct(private readonly PerformanceService $service) {}

    protected string $model = PerfReview::class;

    protected string $resource = ReviewResource::class;

    protected string $label = 'Review';

    /** @var array<int, string> */
    protected array $searchable = ['comments'];

    /** @var array<int, string> */
    protected array $orderBy = ['id'];

    protected bool $supportsActiveFilter = false;

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('cycle_id')) {
            $query->where('cycle_id', (int) $request->input('cycle_id'));
        }

        if ($request->filled('employee_id')) {
            $query->where('employee_id', (int) $request->input('employee_id'));
        }

        if ($request->filled('review_type')) {
            $query->where('review_type', (string) $request->input('review_type'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }
    }

    /**
     * Submit a review (`draft -> submitted`).
     */
    public function submit(string $id): JsonResponse
    {
        $review = PerfReview::query()->findOrFail($id);
        $review = $this->service->submitReview($review);

        return $this->respond($review, 200, 'Review submitted successfully');
    }

    /**
     * Resolve and stamp the increment recommendation for a review's score
     * (data record only; no payroll effect).
     */
    public function recommendIncrement(string $id): JsonResponse
    {
        $review = PerfReview::query()->findOrFail($id);
        $review = $this->service->recommendIncrement($review);

        return $this->respond($review, 200, 'Increment recommendation recorded');
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'cycle_id' => ['nullable', 'integer', Rule::exists(PerfReviewCycle::class, 'id')],
            'participant_id' => ['nullable', 'integer', Rule::exists(PerfReviewCycleParticipant::class, 'id')],
            'employee_id' => ['required', 'integer', 'min:1'],
            'reviewer_employee_id' => ['nullable', 'integer', 'min:1'],
            'review_type' => ['nullable', Rule::in(PerfReview::TYPES)],
            'score' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'comments' => ['nullable', 'string'],
            'strengths' => ['nullable', 'string'],
            'improvements' => ['nullable', 'string'],
            'status' => ['nullable', Rule::in(PerfReview::STATUSES)],
            'submitted_at' => ['nullable', 'date'],
        ];
    }
}
