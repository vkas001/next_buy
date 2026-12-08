<?php

declare(strict_types=1);

namespace Ibiz\Modules\Performance\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Performance\Http\Resources\ReviewCycleParticipantResource;
use Ibiz\Modules\Performance\Http\Resources\ReviewCycleResource;
use Ibiz\Modules\Performance\Models\PerfReviewCycle;
use Ibiz\Modules\Performance\Models\PerfReviewCycleParticipant;
use Ibiz\Modules\Performance\Services\PerformanceService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PerfReviewCycleController extends ModuleCrudController
{
    public function __construct(private readonly PerformanceService $service) {}

    protected string $model = PerfReviewCycle::class;

    protected string $resource = ReviewCycleResource::class;

    protected string $label = 'Review cycle';

    /** @var array<int, string> */
    protected array $searchable = ['name'];

    /** @var array<int, string> */
    protected array $orderBy = ['id'];

    protected bool $supportsActiveFilter = false;

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }
    }

    /**
     * Close a cycle (`draft|open -> closed`).
     */
    public function close(string $id): JsonResponse
    {
        $cycle = PerfReviewCycle::query()->findOrFail($id);
        $cycle = $this->service->closeCycle($cycle);

        return $this->respond($cycle, 200, 'Review cycle closed successfully');
    }

    /**
     * List the participants enrolled in a cycle.
     */
    public function participants(string $id): JsonResponse
    {
        $cycle = PerfReviewCycle::query()->findOrFail($id);

        $rows = PerfReviewCycleParticipant::query()
            ->where('cycle_id', $cycle->id)
            ->orderBy('id')
            ->get();

        return response()->json([
            'success' => true,
            'data' => ReviewCycleParticipantResource::collection($rows)->resolve(),
        ]);
    }

    /**
     * Enrol a participant (reviewee + reviewer + review type) in a cycle.
     */
    public function storeParticipant(Request $request, string $id): JsonResponse
    {
        $cycle = PerfReviewCycle::query()->findOrFail($id);

        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'min:1'],
            'reviewer_employee_id' => ['nullable', 'integer', 'min:1'],
            'review_type' => ['nullable', Rule::in(PerfReviewCycleParticipant::TYPES)],
        ]);

        $participant = $this->service->addParticipant($cycle, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Participant enrolled successfully',
            'data' => (new ReviewCycleParticipantResource($participant))->resolve(),
        ], 201);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'period_from' => ['required', 'date'],
            'period_to' => ['required', 'date', 'after_or_equal:period_from'],
            'status' => ['nullable', Rule::in(PerfReviewCycle::STATUSES)],
            'opened_at' => ['nullable', 'date'],
        ];
    }
}
