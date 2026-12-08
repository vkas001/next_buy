<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Http\Controllers;

use Ibiz\Modules\Hrm\Http\Requests\StoreGradeRequest;
use Ibiz\Modules\Hrm\Http\Requests\UpdateGradeRequest;
use Ibiz\Modules\Hrm\Http\Resources\GradeResource;
use Ibiz\Modules\Hrm\Models\HrmGrade;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Company-tier grades / levels (plan §4.1).
 */
class GradeController extends AbstractHrmMasterController
{
    protected string $model = HrmGrade::class;

    protected string $resource = GradeResource::class;

    protected string $label = 'Grade';

    /** @var list<string> */
    protected array $searchable = ['name'];

    /** @var list<string> */
    protected array $sortable = ['id', 'name', 'level', 'created_at', 'updated_at'];

    protected string $defaultSort = 'level';

    public function store(StoreGradeRequest $request): JsonResponse
    {
        $row = HrmGrade::create($request->validated());

        return (new GradeResource($row))->response()->setStatusCode(201);
    }

    public function update(UpdateGradeRequest $request, string $id): JsonResource
    {
        $row = HrmGrade::findOrFail($id);
        $row->update($request->validated());

        return new GradeResource($row->refresh());
    }
}
