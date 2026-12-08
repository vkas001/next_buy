<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Http\Controllers;

use Ibiz\Modules\Hrm\Enums\EmploymentStatus;
use Ibiz\Modules\Hrm\Http\Requests\LinkEmployeeLoginRequest;
use Ibiz\Modules\Hrm\Http\Requests\StoreEmployeeRequest;
use Ibiz\Modules\Hrm\Http\Requests\TerminateEmployeeRequest;
use Ibiz\Modules\Hrm\Http\Requests\UpdateEmployeeRequest;
use Ibiz\Modules\Hrm\Http\Resources\EmployeeListResource;
use Ibiz\Modules\Hrm\Http\Resources\EmployeeResource;
use Ibiz\Modules\Hrm\Models\HrmEmployee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;

/**
 * Company-tier employees (plan §4.2): the HR record itself, with the optional
 * 1:1 login link and the `draft -> active -> ... -> terminated` lifecycle.
 *
 * Employee-first creation: the HR row exists with or without a login; a
 * separate action links an existing company user.
 */
class EmployeeController extends AbstractHrmMasterController
{
    protected string $model = HrmEmployee::class;

    protected string $resource = EmployeeResource::class;

    protected ?string $listResource = EmployeeListResource::class;

    protected string $label = 'Employee';

    /** @var list<string> */
    protected array $searchable = ['employee_code', 'first_name', 'last_name', 'work_email', 'personal_email', 'phone'];

    /** @var list<string> */
    protected array $sortable = ['id', 'employee_code', 'first_name', 'last_name', 'joined_on', 'status', 'created_at', 'updated_at'];

    protected string $defaultSort = 'id';

    protected string $defaultDirection = 'asc';

    /** @var list<string> */
    protected array $with = ['department', 'designation', 'grade', 'employmentType', 'costCentre'];

    public function store(StoreEmployeeRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['status'] ??= EmploymentStatus::Draft->value;
        $data['created_by'] = $request->user()?->id;

        $row = HrmEmployee::create($data);

        return (new EmployeeResource($row->load($this->with)))->response()->setStatusCode(201);
    }

    public function update(UpdateEmployeeRequest $request, string $id): JsonResource
    {
        $row = HrmEmployee::findOrFail($id);
        $data = $request->validated();

        if (array_key_exists('status', $data) && $data['status'] !== $row->status?->value) {
            $this->assertTransitionAllowed($row, EmploymentStatus::from($data['status']));
        }

        $data['updated_by'] = $request->user()?->id;

        $row->update($data);

        return new EmployeeResource($row->refresh()->load($this->with));
    }

    /**
     * Link an existing company-DB user to this employee (1:1, optional).
     */
    public function linkLogin(LinkEmployeeLoginRequest $request, string $id): JsonResource
    {
        $row = HrmEmployee::findOrFail($id);

        if ($row->hasLogin()) {
            abort(422, 'This employee already has a linked login.');
        }

        $userId = (int) $request->validated('user_id');

        if (HrmEmployee::query()->where('user_id', $userId)->exists()) {
            abort(422, 'That company user is already linked to another employee.');
        }

        $row->update(['user_id' => $userId]);

        return new EmployeeResource($row->refresh()->load($this->with));
    }

    /**
     * Terminate an employee (terminal state) and deactivate the linked login.
     */
    public function terminate(TerminateEmployeeRequest $request, string $id): JsonResource
    {
        $row = HrmEmployee::findOrFail($id);

        if ($row->isTerminated()) {
            abort(422, 'This employee is already terminated.');
        }

        $data = $request->validated();

        DB::connection('company')->transaction(function () use ($row, $data): void {
            $row->update([
                'status' => EmploymentStatus::Terminated->value,
                'exited_on' => $data['exited_on'] ?? now()->toDateString(),
                'exited_on_bs' => $data['exited_on_bs'] ?? null,
                'notes' => $data['notes'] ?? $row->notes,
            ]);

            if ($row->user_id !== null) {
                DB::connection('company')->table('users')
                    ->where('id', $row->user_id)
                    ->update(['is_active' => false, 'updated_at' => now()]);
            }
        });

        return new EmployeeResource($row->refresh()->load($this->with));
    }

    protected function applyIndexFilters(Request $request, Builder $query): void
    {
        if ($request->filled('department_id')) {
            $query->where('department_id', $request->integer('department_id'));
        }

        if ($request->filled('designation_id')) {
            $query->where('designation_id', $request->integer('designation_id'));
        }

        if ($request->filled('employment_type_id')) {
            $query->where('employment_type_id', $request->integer('employment_type_id'));
        }

        if ($request->filled('primary_branch_id')) {
            $query->where('primary_branch_id', $request->integer('primary_branch_id'));
        }

        if ($request->filled('cost_centre_id')) {
            $query->where('cost_centre_id', $request->integer('cost_centre_id'));
        }

        if ($request->filled('status')) {
            $status = (string) $request->input('status');

            if (in_array($status, EmploymentStatus::values(), true)) {
                $query->where('status', $status);
            }
        }
    }

    private function assertTransitionAllowed(HrmEmployee $employee, EmploymentStatus $target): void
    {
        if ($target === EmploymentStatus::Terminated) {
            abort(422, 'Use the terminate action to terminate an employee.');
        }

        $current = $employee->status ?? EmploymentStatus::Draft;

        if (! in_array($target, $current->reversibleTargets(), true)) {
            abort(422, "Cannot move an employee from '{$current->value}' to '{$target->value}'.");
        }
    }
}
