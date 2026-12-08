<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\School\Http\Resources\SchoolSectionSubjectResource;
use Ibiz\Modules\School\Models\SchoolSection;
use Ibiz\Modules\School\Models\SchoolSectionSubject;
use Ibiz\Modules\School\Models\SchoolSubject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SchoolSectionSubjectController extends ModuleCrudController
{
    protected string $model = SchoolSectionSubject::class;

    protected string $resource = SchoolSectionSubjectResource::class;

    protected string $label = 'Section subject';

    /** @var array<int, string> */
    protected array $searchable = [];

    /** @var array<int, string> */
    protected array $orderBy = ['section_id', 'subject_id'];

    protected bool $supportsActiveFilter = true;

    /** @var array<int, string> */
    protected array $with = ['section', 'subject'];

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'section_id' => ['required', 'integer', Rule::exists(SchoolSection::class, 'id')],
            'subject_id' => [
                'required',
                'integer',
                Rule::exists(SchoolSubject::class, 'id'),
                Rule::unique(SchoolSectionSubject::class, 'subject_id')
                    ->where('section_id', (int) request()->input('section_id'))
                    ->ignore($id),
            ],
            'teacher_employee_id' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['boolean'],
        ];
    }

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('section_id')) {
            $query->where('section_id', (int) $request->input('section_id'));
        }

        if ($request->filled('subject_id')) {
            $query->where('subject_id', (int) $request->input('subject_id'));
        }
    }
}
