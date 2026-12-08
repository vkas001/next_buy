<?php

declare(strict_types=1);

namespace Ibiz\Modules\Learning\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Learning\Http\Resources\SkillMatrixResource;
use Ibiz\Modules\Learning\Models\LearnSkillMatrix;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class SkillMatrixController extends ModuleCrudController
{
    protected string $model = LearnSkillMatrix::class;

    protected string $resource = SkillMatrixResource::class;

    protected string $label = 'Skill';

    /** @var array<int, string> */
    protected array $searchable = ['skill'];

    /** @var array<int, string> */
    protected array $orderBy = ['skill'];

    protected bool $supportsActiveFilter = true;

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('hrm_employee_id')) {
            $query->where('hrm_employee_id', (int) $request->input('hrm_employee_id'));
        }

        if ($request->filled('skill')) {
            $query->where('skill', 'like', '%'.(string) $request->input('skill').'%');
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'hrm_employee_id' => ['required', 'integer', 'min:1'],
            'skill' => ['required', 'string', 'max:120'],
            'level' => ['required', 'integer', 'min:'.LearnSkillMatrix::MIN_LEVEL, 'max:'.LearnSkillMatrix::MAX_LEVEL],
            'assessed_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'is_active' => ['boolean'],
        ];
    }
}
