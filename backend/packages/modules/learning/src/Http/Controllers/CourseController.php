<?php

declare(strict_types=1);

namespace Ibiz\Modules\Learning\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Learning\Http\Resources\CourseResource;
use Ibiz\Modules\Learning\Models\LearnCourse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CourseController extends ModuleCrudController
{
    protected string $model = LearnCourse::class;

    protected string $resource = CourseResource::class;

    protected string $label = 'Course';

    /** @var array<int, string> */
    protected array $searchable = ['code', 'title', 'category'];

    /** @var array<int, string> */
    protected array $orderBy = ['title'];

    protected bool $supportsActiveFilter = true;

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('category')) {
            $query->where('category', (string) $request->input('category'));
        }

        if ($request->filled('delivery_mode')) {
            $query->where('delivery_mode', (string) $request->input('delivery_mode'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'code' => ['required', 'string', 'max:60', Rule::unique(LearnCourse::class, 'code')->ignore($id)->whereNull('deleted_at')],
            'title' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:60'],
            'delivery_mode' => ['nullable', Rule::in(LearnCourse::DELIVERY_MODES)],
            'duration_hours' => ['nullable', 'integer', 'min:0'],
            'validity_months' => ['nullable', 'integer', 'min:0'],
            'description' => ['nullable', 'string'],
            'is_active' => ['boolean'],
        ];
    }
}
