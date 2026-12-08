<?php

declare(strict_types=1);

namespace Ibiz\Modules\Performance\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Performance\Http\Resources\GoalResource;
use Ibiz\Modules\Performance\Models\PerfGoal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PerfGoalController extends ModuleCrudController
{
    protected string $model = PerfGoal::class;

    protected string $resource = GoalResource::class;

    protected string $label = 'Goal';

    /** @var array<int, string> */
    protected array $searchable = ['title', 'period'];

    /** @var array<int, string> */
    protected array $orderBy = ['id'];

    protected bool $supportsActiveFilter = true;

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('employee_id')) {
            $query->where('employee_id', (int) $request->input('employee_id'));
        }

        if ($request->filled('type')) {
            $query->where('type', (string) $request->input('type'));
        }

        if ($request->filled('period')) {
            $query->where('period', (string) $request->input('period'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'employee_id' => ['nullable', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'type' => ['nullable', Rule::in(PerfGoal::TYPES)],
            'period' => ['nullable', 'string', 'max:32'],
            'target_value' => ['nullable', 'numeric', 'min:0'],
            'actual_value' => ['nullable', 'numeric', 'min:0'],
            'unit' => ['nullable', 'string', 'max:24'],
            'weight' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'status' => ['nullable', Rule::in(PerfGoal::STATUSES)],
            'due_on' => ['nullable', 'date'],
            'is_active' => ['boolean'],
        ];
    }
}
