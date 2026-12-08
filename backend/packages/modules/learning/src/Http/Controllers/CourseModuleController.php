<?php

declare(strict_types=1);

namespace Ibiz\Modules\Learning\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Learning\Http\Resources\CourseModuleResource;
use Ibiz\Modules\Learning\Models\LearnCourse;
use Ibiz\Modules\Learning\Models\LearnCourseModule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CourseModuleController extends ModuleCrudController
{
    protected string $model = LearnCourseModule::class;

    protected string $resource = CourseModuleResource::class;

    protected string $label = 'Course module';

    /** @var array<int, string> */
    protected array $searchable = ['title'];

    /** @var array<int, string> */
    protected array $orderBy = ['sort_order', 'id'];

    protected bool $supportsActiveFilter = true;

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('course_id')) {
            $query->where('course_id', (int) $request->input('course_id'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'course_id' => ['required', 'integer', Rule::exists(LearnCourse::class, 'id')],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ];
    }
}
