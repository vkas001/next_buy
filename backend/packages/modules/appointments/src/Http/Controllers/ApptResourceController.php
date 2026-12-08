<?php

declare(strict_types=1);

namespace Ibiz\Modules\Appointments\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Appointments\Http\Resources\ApptResourceResource;
use Ibiz\Modules\Appointments\Models\ApptDepartment;
use Ibiz\Modules\Appointments\Models\ApptResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ApptResourceController extends ModuleCrudController
{
    protected string $model = ApptResource::class;

    protected string $resource = ApptResourceResource::class;

    protected string $label = 'Resource';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'code', 'resource_type'];

    /** @var array<int, string> */
    protected array $orderBy = ['name'];

    protected bool $supportsActiveFilter = true;

    /** @var array<int, string> */
    protected array $with = ['department'];

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('resource_type')) {
            $query->where('resource_type', (string) $request->input('resource_type'));
        }

        if ($request->filled('department_id')) {
            $query->where('department_id', (int) $request->input('department_id'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'department_id' => ['nullable', 'integer', Rule::exists(ApptDepartment::class, 'id')],
            'resource_type' => ['required', Rule::in(ApptResource::TYPES)],
            'code' => ['required', 'string', 'max:60', Rule::unique(ApptResource::class, 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:255'],
            'capacity' => ['nullable', 'integer', 'min:1'],
            'color' => ['nullable', 'string', 'max:30'],
            'attributes' => ['nullable', 'array'],
            'is_active' => ['boolean'],
        ];
    }
}
