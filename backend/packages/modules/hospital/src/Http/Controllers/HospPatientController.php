<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospital\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Hospital\Http\Resources\HospPatientResource;
use Ibiz\Modules\Hospital\Models\HospPatient;
use Illuminate\Validation\Rule;

class HospPatientController extends ModuleCrudController
{
    protected string $model = HospPatient::class;

    protected string $resource = HospPatientResource::class;

    protected string $label = 'Patient';

    /** @var array<int, string> */
    protected array $searchable = ['patient_no'];

    /** @var array<int, string> */
    protected array $orderBy = ['patient_no'];

    protected bool $supportsActiveFilter = true;

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'party_profile_id' => ['nullable', 'integer'],
            'patient_no' => ['required', 'string', 'max:60', Rule::unique(HospPatient::class, 'patient_no')->ignore($id)],
            'dob' => ['nullable', 'date'],
            'gender' => ['nullable', 'string', 'max:20'],
            'blood_group' => ['nullable', 'string', 'max:20'],
            'emergency_contact' => ['nullable', 'string', 'max:120'],
            'allergies' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['boolean'],
        ];
    }
}
