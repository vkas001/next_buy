<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Http\Controllers;

use Ibiz\Modules\Hrm\Http\Requests\StoreEmploymentTypeRequest;
use Ibiz\Modules\Hrm\Http\Requests\UpdateEmploymentTypeRequest;
use Ibiz\Modules\Hrm\Http\Resources\EmploymentTypeResource;
use Ibiz\Modules\Hrm\Models\HrmEmploymentType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Company-tier employment types (plan §4.1).
 */
class EmploymentTypeController extends AbstractHrmMasterController
{
    protected string $model = HrmEmploymentType::class;

    protected string $resource = EmploymentTypeResource::class;

    protected string $label = 'Employment type';

    /** @var list<string> */
    protected array $searchable = ['name', 'code'];

    /** @var list<string> */
    protected array $sortable = ['id', 'name', 'code', 'created_at', 'updated_at'];

    protected string $defaultSort = 'name';

    protected string $defaultDirection = 'asc';

    public function store(StoreEmploymentTypeRequest $request): JsonResponse
    {
        $row = HrmEmploymentType::create($request->validated());

        return (new EmploymentTypeResource($row))->response()->setStatusCode(201);
    }

    public function update(UpdateEmploymentTypeRequest $request, string $id): JsonResource
    {
        $row = HrmEmploymentType::findOrFail($id);
        $row->update($request->validated());

        return new EmploymentTypeResource($row->refresh());
    }
}
