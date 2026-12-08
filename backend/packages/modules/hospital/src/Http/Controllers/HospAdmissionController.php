<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospital\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Hospital\Http\Resources\HospAdmissionResource;
use Ibiz\Modules\Hospital\Http\Resources\HospBedResource;
use Ibiz\Modules\Hospital\Models\HospAdmission;
use Ibiz\Modules\Hospital\Models\HospBed;
use Ibiz\Modules\Hospital\Models\HospPatient;
use Ibiz\Modules\Hospital\Services\HospitalWardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * In-patient admissions: admit / transfer / discharge / cancel, plus the
 * occupancy board.
 */
class HospAdmissionController extends Controller
{
    public function __construct(private readonly HospitalWardService $service) {}

    public function index(Request $request): JsonResponse
    {
        $query = HospAdmission::query()->with(['patient', 'bed']);

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('patient_id')) {
            $query->where('patient_id', (int) $request->input('patient_id'));
        }

        $query->orderByDesc('id');
        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return response()->json([
            'success' => true,
            'data' => HospAdmissionResource::collection($query->paginate($perPage))->resolve(),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $admission = HospAdmission::query()->with(['patient', 'bed'])->findOrFail($id);

        return response()->json(['success' => true, 'data' => (new HospAdmissionResource($admission))->resolve()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'patient_id' => ['required', 'integer', Rule::exists(HospPatient::class, 'id')],
            'bed_id' => ['nullable', 'integer', Rule::exists(HospBed::class, 'id')],
            'practitioner_id' => ['nullable', 'integer'],
            'encounter_id' => ['nullable', 'integer'],
            'admitted_at' => ['nullable', 'date'],
            'diagnosis' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $admission = $this->service->admit($validated);

        return response()->json([
            'success' => true,
            'message' => 'Patient admitted',
            'data' => (new HospAdmissionResource($admission))->resolve(),
        ], 201);
    }

    public function transfer(Request $request, string $id): JsonResponse
    {
        $admission = HospAdmission::query()->findOrFail($id);
        $validated = $request->validate(['bed_id' => ['required', 'integer', Rule::exists(HospBed::class, 'id')]]);

        $admission = $this->service->transfer($admission, (int) $validated['bed_id']);

        return response()->json([
            'success' => true,
            'message' => 'Patient transferred',
            'data' => (new HospAdmissionResource($admission))->resolve(),
        ]);
    }

    public function discharge(Request $request, string $id): JsonResponse
    {
        $admission = HospAdmission::query()->findOrFail($id);
        $validated = $request->validate([
            'diagnosis' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $admission = $this->service->discharge($admission, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Patient discharged',
            'data' => (new HospAdmissionResource($admission))->resolve(),
        ]);
    }

    public function cancel(string $id): JsonResponse
    {
        $admission = HospAdmission::query()->findOrFail($id);
        $admission = $this->service->cancel($admission);

        return response()->json([
            'success' => true,
            'message' => 'Admission cancelled',
            'data' => (new HospAdmissionResource($admission))->resolve(),
        ]);
    }

    public function occupancy(): JsonResponse
    {
        $beds = HospBed::query()->with('ward')->orderBy('ward_id')->orderBy('number')->get();

        return response()->json([
            'success' => true,
            'data' => [
                'summary' => [
                    'total' => $beds->count(),
                    'occupied' => $beds->where('status', HospBed::STATUS_OCCUPIED)->count(),
                    'available' => $beds->where('status', HospBed::STATUS_AVAILABLE)->count(),
                    'maintenance' => $beds->where('status', HospBed::STATUS_MAINTENANCE)->count(),
                ],
                'beds' => HospBedResource::collection($beds)->resolve(),
            ],
        ]);
    }
}
