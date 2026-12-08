<?php

declare(strict_types=1);

namespace Ibiz\Modules\Learning\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Learning\Http\Resources\LessonResource;
use Ibiz\Modules\Learning\Models\LearnCourseModule;
use Ibiz\Modules\Learning\Models\LearnLesson;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LessonController extends ModuleCrudController
{
    protected string $model = LearnLesson::class;

    protected string $resource = LessonResource::class;

    protected string $label = 'Lesson';

    /** @var array<int, string> */
    protected array $searchable = ['title'];

    /** @var array<int, string> */
    protected array $orderBy = ['sort_order', 'id'];

    protected bool $supportsActiveFilter = true;

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('module_id')) {
            $query->where('module_id', (int) $request->input('module_id'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'module_id' => ['required', 'integer', Rule::exists(LearnCourseModule::class, 'id')],
            'title' => ['required', 'string', 'max:255'],
            'content_type' => ['required', Rule::in(LearnLesson::CONTENT_TYPES)],
            'content_url' => ['nullable', 'string', 'max:500'],
            'duration_minutes' => ['nullable', 'integer', 'min:0'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ];
    }
}
