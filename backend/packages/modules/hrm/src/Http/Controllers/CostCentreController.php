<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Http\Controllers;

use Ibiz\Modules\Hrm\Http\Requests\StoreCostCentreRequest;
use Ibiz\Modules\Hrm\Http\Requests\UpdateCostCentreRequest;
use Ibiz\Modules\Hrm\Http\Resources\CostCentreResource;
use Ibiz\Modules\Hrm\Models\HrmCostCentre;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Company-tier cost centres (plan §16 H13) — optional costing buckets an
 * employee can be posted to.
 */
class CostCentreController extends AbstractHrmMasterController
{
    protected string $model = HrmCostCentre::class;

    protected string $resource = CostCentreResource::class;

    protected string $label = 'Cost Centre';

    /** @var list<string> */
    protected array $searchable = ['name', 'code'];

    /** @var list<string> */
    protected array $sortable = ['id', 'name', 'code', 'sort_order', 'created_at', 'updated_at'];

    protected string $defaultSort = 'sort_order';

    protected string $defaultDirection = 'asc';

    public function store(StoreCostCentreRequest $request): JsonResponse
    {
        $row = HrmCostCentre::create($request->validated());

        return (new CostCentreResource($row))->response()->setStatusCode(201);
    }

    public function update(UpdateCostCentreRequest $request, string $id): JsonResource
    {
        $row = HrmCostCentre::findOrFail($id);
        $row->update($request->validated());

        return new CostCentreResource($row->refresh());
    }

    protected function applyIndexFilters(Request $request, Builder $query): void
    {
        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->integer('branch_id'));
        }
    }
}
