<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\School\Http\Resources\SchoolExamSubjectResource;
use Ibiz\Modules\School\Models\SchoolExamination;
use Ibiz\Modules\School\Models\SchoolExamSubject;
use Ibiz\Modules\School\Models\SchoolSubject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SchoolExamSubjectController extends ModuleCrudController
{
    protected string $model = SchoolExamSubject::class;

    protected string $resource = SchoolExamSubjectResource::class;

    protected string $label = 'Exam subject';

    /** @var array<int, string> */
    protected array $searchable = [];

    /** @var array<int, string> */
    protected array $orderBy = ['id'];

    protected bool $supportsActiveFilter = true;

    /** @var array<int, string> */
    protected array $with = ['subject'];

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('examination_id')) {
            $query->where('examination_id', (int) $request->input('examination_id'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        $examinationId = (int) request()->input('examination_id');

        return [
            'examination_id' => ['required', 'integer', Rule::exists(SchoolExamination::class, 'id')],
            'subject_id' => [
                'required',
                'integer',
                Rule::exists(SchoolSubject::class, 'id'),
                Rule::unique(SchoolExamSubject::class, 'subject_id')
                    ->where(fn ($q) => $q->where('examination_id', $examinationId))
                    ->ignore($id),
            ],
            'max_marks' => ['nullable', 'numeric', 'min:0'],
            'pass_marks' => ['nullable', 'numeric', 'min:0', 'lte:max_marks'],
            'is_active' => ['boolean'],
        ];
    }
}
