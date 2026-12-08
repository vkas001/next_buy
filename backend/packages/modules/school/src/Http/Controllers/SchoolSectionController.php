<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\School\Http\Resources\SchoolSectionResource;
use Ibiz\Modules\School\Models\SchoolAttendance;
use Ibiz\Modules\School\Models\SchoolClass;
use Ibiz\Modules\School\Models\SchoolSection;
use Ibiz\Modules\School\Models\SchoolStudent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SchoolSectionController extends ModuleCrudController
{
    protected string $model = SchoolSection::class;

    protected string $resource = SchoolSectionResource::class;

    protected string $label = 'Section';

    /** @var array<int, string> */
    protected array $searchable = ['name'];

    /** @var array<int, string> */
    protected array $orderBy = ['class_id', 'name'];

    protected bool $supportsActiveFilter = true;

    /** @var array<int, string> */
    protected array $with = ['schoolClass'];

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'class_id' => ['required', 'integer', Rule::exists(SchoolClass::class, 'id')],
            'name' => ['required', 'string', 'max:255'],
            'capacity' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ];
    }

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('class_id')) {
            $query->where('class_id', (int) $request->input('class_id'));
        }
    }

    /**
     * Class roster for a section, optionally annotated with the day's
     * attendance: `GET sections/{id}/roster?date=YYYY-MM-DD`.
     */
    public function roster(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'date' => ['nullable', 'date'],
        ]);

        $section = SchoolSection::query()->findOrFail($id);
        $date = $validated['date'] ?? null;

        $students = SchoolStudent::query()
            ->where('section_id', $section->id)
            ->where('is_active', true)
            ->orderBy('roll_no')
            ->orderBy('admission_no')
            ->get();

        $attendance = $date === null
            ? collect()
            : SchoolAttendance::query()
                ->where('section_id', $section->id)
                ->where('date', $date)
                ->whereIn('student_id', $students->pluck('id'))
                ->get()
                ->keyBy('student_id');

        return response()->json([
            'success' => true,
            'data' => [
                'section' => (new SchoolSectionResource($section->load('schoolClass')))->resolve(),
                'date' => $date,
                'students' => $students->map(fn (SchoolStudent $student): array => [
                    'id' => $student->id,
                    'admission_no' => $student->admission_no,
                    'roll_no' => $student->roll_no,
                    'guardian_name' => $student->guardian_name,
                    'attendance_status' => $attendance->get($student->id)?->status,
                ])->all(),
            ],
        ]);
    }
}
