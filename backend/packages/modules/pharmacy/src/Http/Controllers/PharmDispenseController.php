<?php

declare(strict_types=1);

namespace Ibiz\Modules\Pharmacy\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Pharmacy\Http\Resources\PharmDispenseResource;
use Ibiz\Modules\Pharmacy\Models\PharmBatch;
use Ibiz\Modules\Pharmacy\Models\PharmDispense;
use Ibiz\Modules\Pharmacy\Models\PharmDrug;
use Ibiz\Modules\Pharmacy\Services\PharmacyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Company-tier dispensing: create a draft, list/show, dispense (FEFO) and
 * return. Stock movement and server-side total recomputation live in
 * PharmacyService.
 */
class PharmDispenseController extends Controller
{
    public function __construct(private readonly PharmacyService $service) {}

    public function index(Request $request): JsonResponse
    {
        $query = PharmDispense::query()->with(['lines.drug']);

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('patient_party_profile_id')) {
            $query->where('patient_party_profile_id', (int) $request->input('patient_party_profile_id'));
        }

        $query->orderByDesc('id');

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return response()->json([
            'success' => true,
            'data' => PharmDispenseResource::collection($query->paginate($perPage))->resolve(),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $dispense = PharmDispense::query()->with(['lines.drug'])->findOrFail($id);

        return response()->json(['success' => true, 'data' => (new PharmDispenseResource($dispense))->resolve()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate($this->rules());

        $dispense = $this->service->create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Dispense created successfully',
            'data' => (new PharmDispenseResource($dispense))->resolve(),
        ], 201);
    }

    public function dispense(string $id): JsonResponse
    {
        $dispense = PharmDispense::query()->findOrFail($id);
        $dispense = $this->service->dispense($dispense);

        return response()->json([
            'success' => true,
            'message' => 'Dispense completed successfully',
            'data' => (new PharmDispenseResource($dispense))->resolve(),
        ]);
    }

    public function returnDispense(string $id): JsonResponse
    {
        $dispense = PharmDispense::query()->findOrFail($id);
        $dispense = $this->service->returnDispense($dispense);

        return response()->json([
            'success' => true,
            'message' => 'Dispense returned successfully',
            'data' => (new PharmDispenseResource($dispense))->resolve(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        return [
            'patient_party_profile_id' => ['nullable', 'integer'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.drug_id' => ['required', 'integer', Rule::exists(PharmDrug::class, 'id')],
            'lines.*.batch_id' => ['nullable', 'integer', Rule::exists(PharmBatch::class, 'id')],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit_price_minor' => ['required', 'integer', 'min:0'],
        ];
    }
}
