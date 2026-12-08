<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospital\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Hospital\Http\Resources\HospEncounterResource;
use Ibiz\Modules\Hospital\Http\Resources\HospPrescriptionResource;
use Ibiz\Modules\Hospital\Models\HospEncounter;
use Ibiz\Modules\Hospital\Models\HospPatient;
use Ibiz\Modules\Hospital\Models\HospPractitioner;
use Ibiz\Modules\Hospital\Services\HospitalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Company-tier encounters: list/show, open (from a patient, optionally linking
 * a shared appointments id), append prescriptions, and close. The workflows
 * live in HospitalService.
 */
class HospEncounterController extends Controller
{
    public function __construct(private readonly HospitalService $service) {}

    public function index(Request $request): JsonResponse
    {
        $query = HospEncounter::query()->with(['patient', 'practitioner']);

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('type')) {
            $query->where('type', (string) $request->input('type'));
        }

        if ($request->filled('patient_id')) {
            $query->where('patient_id', (int) $request->input('patient_id'));
        }

        if ($request->filled('practitioner_id')) {
            $query->where('practitioner_id', (int) $request->input('practitioner_id'));
        }

        if ($request->filled('from')) {
            $query->where('encounter_at', '>=', (string) $request->input('from'));
        }

        if ($request->filled('to')) {
            $query->where('encounter_at', '<=', (string) $request->input('to'));
        }

        $query->orderByDesc('encounter_at')->orderByDesc('id');

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return response()->json([
            'success' => true,
            'data' => HospEncounterResource::collection($query->paginate($perPage))->resolve(),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $encounter = HospEncounter::query()
            ->with(['patient', 'practitioner', 'prescriptions'])
            ->findOrFail($id);

        return response()->json(['success' => true, 'data' => (new HospEncounterResource($encounter))->resolve()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate($this->encounterRules());

        $encounter = $this->service->openEncounter($validated);
        $encounter->load(['patient', 'practitioner', 'prescriptions']);

        return response()->json([
            'success' => true,
            'message' => 'Encounter opened successfully',
            'data' => (new HospEncounterResource($encounter))->resolve(),
        ], 201);
    }

    public function close(string $id): JsonResponse
    {
        $encounter = HospEncounter::query()->findOrFail($id);
        $encounter = $this->service->closeEncounter($encounter);
        $encounter->load(['patient', 'practitioner', 'prescriptions']);

        return response()->json([
            'success' => true,
            'message' => 'Encounter closed successfully',
            'data' => (new HospEncounterResource($encounter))->resolve(),
        ]);
    }

    public function addPrescription(Request $request, string $id): JsonResponse
    {
        $encounter = HospEncounter::query()->findOrFail($id);

        $validated = $request->validate($this->prescriptionRules());

        $prescription = $this->service->addPrescription($encounter, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Prescription added successfully',
            'data' => (new HospPrescriptionResource($prescription))->resolve(),
        ], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function encounterRules(): array
    {
        return [
            'patient_id' => ['required', 'integer', Rule::exists(HospPatient::class, 'id')],
            'practitioner_id' => ['nullable', 'integer', Rule::exists(HospPractitioner::class, 'id')],
            'appointment_id' => ['nullable', 'integer', 'min:1'],
            'type' => ['nullable', Rule::in(HospEncounter::TYPES)],
            'encounter_at' => ['nullable', 'date'],
            'complaint' => ['nullable', 'string', 'max:2000'],
            'diagnosis' => ['nullable', 'string', 'max:2000'],
            'vitals' => ['nullable', 'array'],
            'fee_minor' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function prescriptionRules(): array
    {
        return [
            'drug_name' => ['required', 'string', 'max:255'],
            'dosage' => ['nullable', 'string', 'max:120'],
            'frequency' => ['nullable', 'string', 'max:120'],
            'duration' => ['nullable', 'string', 'max:120'],
            'instructions' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
