<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\School\Http\Resources\SchoolAcademicYearResource;
use Ibiz\Modules\School\Models\SchoolAcademicYear;
use Ibiz\Modules\School\Services\SchoolPromotionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SchoolAcademicYearController extends ModuleCrudController
{
    protected string $model = SchoolAcademicYear::class;

    protected string $resource = SchoolAcademicYearResource::class;

    protected string $label = 'Academic year';

    /** @var array<int, string> */
    protected array $searchable = ['name'];

    /** @var array<int, string> */
    protected array $orderBy = ['start_date'];

    protected bool $supportsActiveFilter = true;

    public function __construct(private readonly SchoolPromotionService $promotion) {}

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * Promote/rollover: copy the source year's active enrollments into the
     * target year, graduating students with no next class.
     * `POST academic-years/{id}/promote`.
     */
    public function promote(Request $request, string $id): JsonResponse
    {
        $source = SchoolAcademicYear::query()->findOrFail($id);

        $validated = $request->validate([
            'target_academic_year_id' => [
                'required', 'integer',
                Rule::exists(SchoolAcademicYear::class, 'id'),
                Rule::notIn([$source->id]),
            ],
        ]);

        $target = SchoolAcademicYear::query()->findOrFail((int) $validated['target_academic_year_id']);

        $result = $this->promotion->promote($source, $target);

        return response()->json([
            'success' => true,
            'message' => 'Promotion complete',
            'data' => array_merge($result, [
                'source_academic_year_id' => $source->id,
                'target_academic_year_id' => $target->id,
            ]),
        ]);
    }
}
