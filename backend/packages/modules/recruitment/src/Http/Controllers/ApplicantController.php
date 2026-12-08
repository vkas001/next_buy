<?php

declare(strict_types=1);

namespace Ibiz\Modules\Recruitment\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Recruitment\Http\Resources\ApplicantResource;
use Ibiz\Modules\Recruitment\Models\RecApplicant;
use Ibiz\Modules\Recruitment\Models\RecJobPosting;
use Ibiz\Modules\Recruitment\Models\RecJobRequisition;
use Ibiz\Modules\Recruitment\Services\RecruitmentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ApplicantController extends ModuleCrudController
{
    public function __construct(private readonly RecruitmentService $service) {}

    protected string $model = RecApplicant::class;

    protected string $resource = ApplicantResource::class;

    protected string $label = 'Applicant';

    /** @var array<int, string> */
    protected array $searchable = ['first_name', 'last_name', 'email', 'phone'];

    /** Kanban order: pipeline columns first, then terminal stages. */
    /** @var array<int, string> */
    protected array $orderBy = ['stage_sort', 'id'];

    protected bool $supportsActiveFilter = true;

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('stage')) {
            $query->where('stage', (string) $request->input('stage'));
        }

        if ($request->filled('requisition_id')) {
            $query->where('requisition_id', (int) $request->input('requisition_id'));
        }

        if ($request->filled('posting_id')) {
            $query->where('posting_id', (int) $request->input('posting_id'));
        }
    }

    /**
     * Hire an applicant and link the HR employee they became (soft reference).
     */
    public function hire(Request $request, string $id): JsonResponse
    {
        $applicant = RecApplicant::query()->findOrFail($id);

        $validated = $request->validate([
            'hrm_employee_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $applicant = $this->service->hire($applicant, isset($validated['hrm_employee_id']) ? (int) $validated['hrm_employee_id'] : null);

        return $this->respond($applicant, 200, 'Applicant hired successfully');
    }

    /**
     * Reject an applicant (terminal stage).
     */
    public function reject(string $id): JsonResponse
    {
        $applicant = RecApplicant::query()->findOrFail($id);
        $applicant = $this->service->reject($applicant);

        return $this->respond($applicant, 200, 'Applicant rejected successfully');
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'requisition_id' => ['nullable', 'integer', Rule::exists(RecJobRequisition::class, 'id')],
            'posting_id' => ['nullable', 'integer', Rule::exists(RecJobPosting::class, 'id')],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'resume_url' => ['nullable', 'url', 'max:500'],
            'source' => ['nullable', 'string', 'max:60'],
            'stage' => ['nullable', Rule::in(RecApplicant::ALL_STAGES)],
            'hrm_employee_id' => ['nullable', 'integer', 'min:1'],
            'notes' => ['nullable', 'string'],
            'is_active' => ['boolean'],
        ];
    }
}
