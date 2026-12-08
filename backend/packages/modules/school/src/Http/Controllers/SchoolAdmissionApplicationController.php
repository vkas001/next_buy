<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\School\Http\Resources\SchoolAdmissionApplicationResource;
use Ibiz\Modules\School\Models\SchoolAdmissionApplication;
use Ibiz\Modules\School\Models\SchoolAdmissionEnquiry;
use Ibiz\Modules\School\Models\SchoolClass;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admissions funnel — applications (optionally from an enquiry). `applicant_no`
 * is auto-numbered when omitted. Admit conversion is deferred.
 */
class SchoolAdmissionApplicationController extends ModuleCrudController
{
    protected string $model = SchoolAdmissionApplication::class;

    protected string $resource = SchoolAdmissionApplicationResource::class;

    protected string $label = 'Admission application';

    /** @var array<int, string> */
    protected array $searchable = ['applicant_no', 'person_name', 'guardian_name', 'guardian_phone'];

    /** @var array<int, string> */
    protected array $orderBy = ['id'];

    protected bool $supportsActiveFilter = false;

    /** @var array<int, string> */
    protected array $with = ['schoolClass'];

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'enquiry_id' => ['nullable', 'integer', Rule::exists(SchoolAdmissionEnquiry::class, 'id')],
            'applicant_no' => ['nullable', 'string', 'max:60', Rule::unique(SchoolAdmissionApplication::class, 'applicant_no')->ignore($id)],
            'person_name' => ['required', 'string', 'max:255'],
            'guardian_name' => ['nullable', 'string', 'max:255'],
            'guardian_phone' => ['nullable', 'string', 'max:30'],
            'class_id' => ['nullable', 'integer', Rule::exists(SchoolClass::class, 'id')],
            'status' => ['nullable', Rule::in(SchoolAdmissionApplication::STATUSES)],
            'applied_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('class_id')) {
            $query->where('class_id', (int) $request->input('class_id'));
        }
    }
}
