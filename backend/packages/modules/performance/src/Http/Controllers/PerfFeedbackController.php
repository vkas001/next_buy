<?php

declare(strict_types=1);

namespace Ibiz\Modules\Performance\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Performance\Http\Resources\FeedbackResource;
use Ibiz\Modules\Performance\Models\PerfFeedback;
use Ibiz\Modules\Performance\Services\PerformanceService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PerfFeedbackController extends ModuleCrudController
{
    public function __construct(private readonly PerformanceService $service) {}

    protected string $model = PerfFeedback::class;

    protected string $resource = FeedbackResource::class;

    protected string $label = 'Feedback';

    /** @var array<int, string> */
    protected array $searchable = ['content'];

    /** @var array<int, string> */
    protected array $orderBy = ['id'];

    protected bool $supportsActiveFilter = false;

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('employee_id')) {
            $query->where('employee_id', (int) $request->input('employee_id'));
        }

        if ($request->filled('type')) {
            $query->where('type', (string) $request->input('type'));
        }

        if ($request->filled('is_pip')) {
            $query->where('is_pip', $request->boolean('is_pip'));
        }
    }

    /**
     * Close an open PIP (`active|extended -> closed`).
     */
    public function closePip(string $id): JsonResponse
    {
        $feedback = PerfFeedback::query()->findOrFail($id);
        $feedback = $this->service->closePip($feedback);

        return $this->respond($feedback, 200, 'PIP closed successfully');
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'employee_id' => ['required', 'integer', 'min:1'],
            'author_employee_id' => ['nullable', 'integer', 'min:1'],
            'type' => ['nullable', Rule::in(PerfFeedback::TYPES)],
            'content' => ['required', 'string'],
            'rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'is_pip' => ['boolean'],
            'pip_status' => ['nullable', Rule::in(PerfFeedback::PIP_STATUSES)],
            'pip_due_on' => ['nullable', 'date'],
            'occurred_on' => ['nullable', 'date'],
            'is_private' => ['boolean'],
        ];
    }
}
