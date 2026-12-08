<?php

declare(strict_types=1);

namespace Ibiz\Modules\Resources\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Resources\Http\Resources\ResourceResource;
use Ibiz\Modules\Resources\Models\Resource;
use Ibiz\Modules\Resources\Models\ResourceType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ResourceController extends ModuleCrudController
{
    protected string $model = Resource::class;

    protected string $resource = ResourceResource::class;

    protected string $label = 'Resource';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'code'];

    /** @var array<int, string> */
    protected array $orderBy = ['name'];

    protected bool $supportsActiveFilter = true;

    /** @var array<int, string> */
    protected array $with = ['type'];

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('resource_type_id')) {
            $query->where('resource_type_id', (int) $request->input('resource_type_id'));
        }

        if ($request->filled('parent_id')) {
            $query->where('parent_id', (int) $request->input('parent_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        $rules = [
            'resource_type_id' => ['required', 'integer', Rule::exists(ResourceType::class, 'id')],
            'parent_id' => ['nullable', 'integer', Rule::exists(Resource::class, 'id')],
            'code' => ['required', 'string', 'max:60', Rule::unique(Resource::class, 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:255'],
            'capacity' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in(Resource::STATUSES)],
            'is_active' => ['boolean'],
        ];

        if ($id !== null) {
            $rules['parent_id'][] = Rule::notIn([$id]);
        }

        return $rules;
    }
}
