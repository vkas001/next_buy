<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Http\Controllers;

use Ibiz\Modules\Hrm\Http\Requests\StoreDesignationRequest;
use Ibiz\Modules\Hrm\Http\Requests\UpdateDesignationRequest;
use Ibiz\Modules\Hrm\Http\Resources\DesignationResource;
use Ibiz\Modules\Hrm\Models\HrmDesignation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Company-tier designations (plan §4.1).
 */
class DesignationController extends AbstractHrmMasterController
{
    protected string $model = HrmDesignation::class;

    protected string $resource = DesignationResource::class;

    protected string $label = 'Designation';

    /** @var list<string> */
    protected array $searchable = ['title', 'code'];

    /** @var list<string> */
    protected array $sortable = ['id', 'title', 'code', 'created_at', 'updated_at'];

    protected string $defaultSort = 'title';

    protected string $defaultDirection = 'asc';

    /** @var list<string> */
    protected array $with = ['grade', 'department'];

    public function store(StoreDesignationRequest $request): JsonResponse
    {
        $row = HrmDesignation::create($request->validated());

        return (new DesignationResource($row->load($this->with)))->response()->setStatusCode(201);
    }

    public function update(UpdateDesignationRequest $request, string $id): JsonResource
    {
        $row = HrmDesignation::findOrFail($id);
        $row->update($request->validated());

        return new DesignationResource($row->refresh()->load($this->with));
    }

    protected function applyIndexFilters(Request $request, Builder $query): void
    {
        if ($request->filled('department_id')) {
            $query->where('department_id', $request->integer('department_id'));
        }

        if ($request->filled('grade_id')) {
            $query->where('grade_id', $request->integer('grade_id'));
        }
    }
}
