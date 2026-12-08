<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospital\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Hospital\Http\Resources\HospLabOrderLineResource;
use Ibiz\Modules\Hospital\Http\Resources\HospLabOrderResource;
use Ibiz\Modules\Hospital\Models\HospLabOrder;
use Ibiz\Modules\Hospital\Models\HospLabOrderLine;
use Ibiz\Modules\Hospital\Models\HospLabTest;
use Ibiz\Modules\Hospital\Models\HospPatient;
use Ibiz\Modules\Hospital\Services\HospitalLabService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Lab orders: create (numbered, server-computed totals), status transitions,
 * and per-line result entry.
 */
class HospLabOrderController extends Controller
{
    public function __construct(private readonly HospitalLabService $service) {}

    public function index(Request $request): JsonResponse
    {
        $query = HospLabOrder::query()->with(['patient', 'lines.labTest']);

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
            'data' => HospLabOrderResource::collection($query->paginate($perPage))->resolve(),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $order = HospLabOrder::query()->with(['patient', 'lines.labTest'])->findOrFail($id);

        return response()->json(['success' => true, 'data' => (new HospLabOrderResource($order))->resolve()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate($this->rules());

        $order = $this->service->createOrder($validated);

        return response()->json([
            'success' => true,
            'message' => 'Lab order created successfully',
            'data' => (new HospLabOrderResource($order))->resolve(),
        ], 201);
    }

    public function setStatus(Request $request, string $id): JsonResponse
    {
        $order = HospLabOrder::query()->findOrFail($id);
        $validated = $request->validate(['status' => ['required', Rule::in(HospLabOrder::STATUSES)]]);

        $order = $this->service->setStatus($order, $validated['status']);

        return response()->json([
            'success' => true,
            'message' => 'Lab order status updated',
            'data' => (new HospLabOrderResource($order))->resolve(),
        ]);
    }

    public function recordResult(Request $request, string $lineId): JsonResponse
    {
        $line = HospLabOrderLine::query()->findOrFail($lineId);

        $validated = $request->validate([
            'result_value' => ['nullable', 'numeric'],
            'result_text' => ['nullable', 'string', 'max:255'],
            'result_flag' => ['nullable', Rule::in(['normal', 'low', 'high', 'critical'])],
        ]);

        $line = $this->service->recordResult($line, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Result recorded',
            'data' => (new HospLabOrderLineResource($line))->resolve(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        return [
            'patient_id' => ['required', 'integer', Rule::exists(HospPatient::class, 'id')],
            'encounter_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.lab_test_id' => ['required', 'integer', Rule::exists(HospLabTest::class, 'id')],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.price_minor' => ['required', 'integer', 'min:0'],
        ];
    }
}
