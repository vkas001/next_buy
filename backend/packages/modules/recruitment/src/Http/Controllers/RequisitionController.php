<?php

declare(strict_types=1);

namespace Ibiz\Modules\Recruitment\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Recruitment\Http\Resources\RequisitionResource;
use Ibiz\Modules\Recruitment\Models\RecJobRequisition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RequisitionController extends ModuleCrudController
{
    protected string $model = RecJobRequisition::class;

    protected string $resource = RequisitionResource::class;

    protected string $label = 'Requisition';

    /** @var array<int, string> */
    protected array $searchable = ['requisition_no', 'title', 'location'];

    /** @var array<int, string> */
    protected array $orderBy = ['requisition_no'];

    protected bool $supportsActiveFilter = true;

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('department_id')) {
            $query->where('department_id', (int) $request->input('department_id'));
        }
    }

    /**
     * Approve a requisition that is pending approval (plan §16 H9).
     */
    public function approve(Request $request, string $id): JsonResponse
    {
        $row = RecJobRequisition::query()->findOrFail($id);

        if ($row->status !== RecJobRequisition::STATUS_PENDING_APPROVAL) {
            return $this->fail('Only a requisition pending approval can be approved.', 422);
        }

        $row->update([
            'status' => RecJobRequisition::STATUS_APPROVED,
            'approved_by' => $request->user()?->id,
            'approved_at' => now(),
        ]);

        return $this->respond($row->refresh(), 200, 'Requisition approved successfully');
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'requisition_no' => ['required', 'string', 'max:60', Rule::unique(RecJobRequisition::class, 'requisition_no')->ignore($id)->whereNull('deleted_at')],
            'title' => ['required', 'string', 'max:255'],
            'department_id' => ['nullable', 'integer', 'min:1'],
            'designation_id' => ['nullable', 'integer', 'min:1'],
            'employment_type_id' => ['nullable', 'integer', 'min:1'],
            'position_count' => ['nullable', 'integer', 'min:1'],
            'location' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'status' => ['nullable', Rule::in(RecJobRequisition::STATUSES)],
            'is_active' => ['boolean'],
        ];
    }
}
