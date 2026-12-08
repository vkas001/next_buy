<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\School\Http\Resources\SchoolExaminationResource;
use Ibiz\Modules\School\Models\SchoolExamination;
use Ibiz\Modules\School\Models\SchoolGradingScheme;
use Illuminate\Validation\Rule;

class SchoolExaminationController extends ModuleCrudController
{
    protected string $model = SchoolExamination::class;

    protected string $resource = SchoolExaminationResource::class;

    protected string $label = 'Examination';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'code', 'term'];

    /** @var array<int, string> */
    protected array $orderBy = ['name'];

    protected bool $supportsActiveFilter = true;

    /** @var array<int, string> */
    protected array $with = ['gradingScheme'];

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:60', Rule::unique(SchoolExamination::class, 'code')->ignore($id)],
            'term' => ['nullable', 'string', 'max:40'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'grading_scheme_id' => ['nullable', 'integer', Rule::exists(SchoolGradingScheme::class, 'id')],
            'is_active' => ['boolean'],
        ];
    }
}
