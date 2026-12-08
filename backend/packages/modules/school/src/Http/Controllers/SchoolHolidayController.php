<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\School\Http\Resources\SchoolHolidayResource;
use Ibiz\Modules\School\Models\SchoolAcademicYear;
use Ibiz\Modules\School\Models\SchoolHoliday;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SchoolHolidayController extends ModuleCrudController
{
    protected string $model = SchoolHoliday::class;

    protected string $resource = SchoolHolidayResource::class;

    protected string $label = 'Holiday';

    /** @var array<int, string> */
    protected array $searchable = ['name'];

    /** @var array<int, string> */
    protected array $orderBy = ['date'];

    protected bool $supportsActiveFilter = false;

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'academic_year_id' => ['nullable', 'integer', Rule::exists(SchoolAcademicYear::class, 'id')],
            'name' => ['required', 'string', 'max:255'],
            'date' => ['required', 'date', Rule::unique(SchoolHoliday::class, 'date')->ignore($id)],
            'date_bs' => ['nullable', 'string', 'max:20'],
            'is_working_day' => ['boolean'],
        ];
    }

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('academic_year_id')) {
            $query->where('academic_year_id', (int) $request->input('academic_year_id'));
        }
    }
}
