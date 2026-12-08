<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\School\Http\Resources\SchoolStudentEnrollmentResource;
use Ibiz\Modules\School\Http\Resources\SchoolStudentResource;
use Ibiz\Modules\School\Models\SchoolAcademicYear;
use Ibiz\Modules\School\Models\SchoolClass;
use Ibiz\Modules\School\Models\SchoolSection;
use Ibiz\Modules\School\Models\SchoolStudent;
use Ibiz\Modules\School\Models\SchoolStudentEnrollment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SchoolStudentController extends ModuleCrudController
{
    protected string $model = SchoolStudent::class;

    protected string $resource = SchoolStudentResource::class;

    protected string $label = 'Student';

    /** @var array<int, string> */
    protected array $searchable = ['admission_no', 'roll_no', 'guardian_name', 'guardian_phone'];

    /** @var array<int, string> */
    protected array $orderBy = ['admission_no'];

    protected bool $supportsActiveFilter = true;

    /** @var array<int, string> */
    protected array $with = ['schoolClass', 'section'];

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'party_profile_id' => ['nullable', 'integer', 'min:1'],
            'admission_no' => ['required', 'string', 'max:60', Rule::unique(SchoolStudent::class, 'admission_no')->ignore($id)],
            'class_id' => ['nullable', 'integer', Rule::exists(SchoolClass::class, 'id')],
            'section_id' => ['nullable', 'integer', Rule::exists(SchoolSection::class, 'id')],
            'roll_no' => ['nullable', 'string', 'max:30'],
            'guardian_name' => ['nullable', 'string', 'max:255'],
            'guardian_phone' => ['nullable', 'string', 'max:30'],
            'is_active' => ['boolean'],
        ];
    }

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('class_id')) {
            $query->where('class_id', (int) $request->input('class_id'));
        }

        if ($request->filled('section_id')) {
            $query->where('section_id', (int) $request->input('section_id'));
        }
    }

    /**
     * Enroll a student: assign the class/section (and optional roll number)
     * for the active school year, and record the year's enrollment row.
     */
    public function enroll(Request $request, string $id): JsonResponse
    {
        $student = SchoolStudent::query()->findOrFail($id);

        $validated = $request->validate([
            'class_id' => ['required', 'integer', Rule::exists(SchoolClass::class, 'id')],
            'section_id' => ['required', 'integer', Rule::exists(SchoolSection::class, 'id')],
            'roll_no' => ['nullable', 'string', 'max:30'],
        ]);

        $student->update($validated);

        $activeYear = SchoolAcademicYear::query()->where('is_active', true)->first();
        if ($activeYear !== null) {
            SchoolStudentEnrollment::query()->updateOrCreate(
                ['student_id' => $student->id, 'academic_year_id' => $activeYear->id],
                [
                    'section_id' => (int) $validated['section_id'],
                    'roll_no' => $validated['roll_no'] ?? null,
                    'status' => SchoolStudentEnrollment::STATUS_ACTIVE,
                    'joined_on' => $activeYear->start_date,
                ],
            );
        }

        $student->refresh()->load($this->with);

        return response()->json([
            'success' => true,
            'message' => 'Student enrolled successfully',
            'data' => (new SchoolStudentResource($student))->resolve(),
        ]);
    }

    /**
     * The student's enrollment history, newest year first: `GET students/{id}/enrollments`.
     */
    public function enrollments(string $id): JsonResponse
    {
        $student = SchoolStudent::query()->findOrFail($id);

        $enrollments = SchoolStudentEnrollment::query()
            ->with(['academicYear', 'section'])
            ->where('student_id', $student->id)
            ->orderByDesc('academic_year_id')
            ->get();

        return response()->json([
            'success' => true,
            'data' => SchoolStudentEnrollmentResource::collection($enrollments)->resolve(),
        ]);
    }
}
