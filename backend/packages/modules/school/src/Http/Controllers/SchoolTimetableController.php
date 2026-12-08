<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\School\Http\Resources\SchoolTimetableSlotResource;
use Ibiz\Modules\School\Models\SchoolSection;
use Ibiz\Modules\School\Models\SchoolSubject;
use Ibiz\Modules\School\Models\SchoolTimetableSlot;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Weekly timetable slots per section. UNIQUE(section_id, day_of_week,
 * period_no) — a duplicate period for a section is rejected by the database and
 * surfaced as a 422.
 */
class SchoolTimetableController extends ModuleCrudController
{
    protected string $model = SchoolTimetableSlot::class;

    protected string $resource = SchoolTimetableSlotResource::class;

    protected string $label = 'Timetable slot';

    /** @var array<int, string> */
    protected array $searchable = ['room'];

    /** @var array<int, string> */
    protected array $orderBy = ['day_of_week', 'period_no'];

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
            'day_of_week' => ['required', 'integer', 'between:0,6'],
            'period_no' => ['required', 'integer', 'min:1'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'subject_id' => ['nullable', 'integer', Rule::exists(SchoolSubject::class, 'id')],
            'teacher_employee_id' => ['nullable', 'integer', 'min:1'],
            'room' => ['nullable', 'string', 'max:60'],
            'is_active' => ['boolean'],
        ];
    }

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('section_id')) {
            $query->where('section_id', (int) $request->input('section_id'));
        }

        if ($request->filled('day_of_week')) {
            $query->where('day_of_week', (int) $request->input('day_of_week'));
        }
    }
}
