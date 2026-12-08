<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Http\Controllers;

use Ibiz\Modules\Hrm\Http\Requests\StoreDepartmentRequest;
use Ibiz\Modules\Hrm\Http\Requests\UpdateDepartmentRequest;
use Ibiz\Modules\Hrm\Http\Resources\DepartmentResource;
use Ibiz\Modules\Hrm\Models\HrmDepartment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Company-tier departments (plan §4.1).
 */
class DepartmentController extends AbstractHrmMasterController
{
    protected string $model = HrmDepartment::class;

    protected string $resource = DepartmentResource::class;

    protected string $label = 'Department';

    /** @var list<string> */
    protected array $searchable = ['name', 'code'];

    /** @var list<string> */
    protected array $sortable = ['id', 'name', 'code', 'sort_order', 'created_at', 'updated_at'];

    protected string $defaultSort = 'sort_order';

    protected string $defaultDirection = 'asc';

    public function store(StoreDepartmentRequest $request): JsonResponse
    {
        $row = HrmDepartment::create($request->validated());

        return (new DepartmentResource($row))->response()->setStatusCode(201);
    }

    public function update(UpdateDepartmentRequest $request, string $id): JsonResource
    {
        $row = HrmDepartment::findOrFail($id);
        $row->update($request->validated());

        return new DepartmentResource($row->refresh());
    }

    protected function applyIndexFilters(Request $request, Builder $query): void
    {
        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->integer('branch_id'));
        }

        if ($request->filled('parent_id')) {
            $query->where('parent_id', $request->integer('parent_id'));
        }
    }
}
