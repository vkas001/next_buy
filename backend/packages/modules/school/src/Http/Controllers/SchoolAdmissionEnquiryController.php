<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\School\Http\Resources\SchoolAdmissionEnquiryResource;
use Ibiz\Modules\School\Models\SchoolAdmissionEnquiry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admissions funnel — enquiry records (walk-in/phone/website/referral).
 */
class SchoolAdmissionEnquiryController extends ModuleCrudController
{
    protected string $model = SchoolAdmissionEnquiry::class;

    protected string $resource = SchoolAdmissionEnquiryResource::class;

    protected string $label = 'Admission enquiry';

    /** @var array<int, string> */
    protected array $searchable = ['person_name', 'guardian_name', 'phone', 'email'];

    /** @var array<int, string> */
    protected array $orderBy = ['id'];

    protected bool $supportsActiveFilter = false;

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'person_name' => ['required', 'string', 'max:255'],
            'guardian_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'source' => ['required', Rule::in(SchoolAdmissionEnquiry::SOURCES)],
            'status' => ['nullable', Rule::in(SchoolAdmissionEnquiry::STATUSES)],
            'notes' => ['nullable', 'string', 'max:255'],
            'assigned_employee_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }
    }
}
