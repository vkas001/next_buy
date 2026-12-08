<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\School\Http\Resources\SchoolFeeInvoiceResource;
use Ibiz\Modules\School\Models\SchoolFeeInvoice;
use Ibiz\Modules\School\Models\SchoolFeeStructure;
use Ibiz\Modules\School\Models\SchoolStudent;
use Ibiz\Modules\School\Services\SchoolFeeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Fee invoices: generate from a structure, record receipts, cancel — with the
 * invoice's paid amount and status kept in sync server-side.
 */
class SchoolFeeInvoiceController extends Controller
{
    public function __construct(private readonly SchoolFeeService $service) {}

    public function index(Request $request): JsonResponse
    {
        $query = SchoolFeeInvoice::query()->with(['student', 'receipts']);

        if ($request->filled('student_id')) {
            $query->where('student_id', (int) $request->input('student_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        $query->orderByDesc('id');
        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return response()->json([
            'success' => true,
            'data' => SchoolFeeInvoiceResource::collection($query->paginate($perPage))->resolve(),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $invoice = SchoolFeeInvoice::query()
            ->with(['student', 'structure.lines.feeHead', 'receipts'])
            ->findOrFail($id);

        return response()->json(['success' => true, 'data' => (new SchoolFeeInvoiceResource($invoice))->resolve()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'student_id' => ['required', 'integer', Rule::exists(SchoolStudent::class, 'id')],
            'structure_id' => ['nullable', 'integer', Rule::exists(SchoolFeeStructure::class, 'id')],
            'period' => ['required', 'string', 'max:40'],
            'issued_on' => ['nullable', 'date'],
            'due_on' => ['nullable', 'date'],
        ]);

        $invoice = $this->service->generateInvoice($validated);

        return response()->json([
            'success' => true,
            'message' => 'Fee invoice generated',
            'data' => (new SchoolFeeInvoiceResource($invoice))->resolve(),
        ], 201);
    }

    public function recordReceipt(Request $request, string $id): JsonResponse
    {
        $invoice = SchoolFeeInvoice::query()->findOrFail($id);

        $validated = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:1'],
            'paid_on' => ['nullable', 'date'],
            'method' => ['nullable', 'string', 'max:40'],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $invoice = $this->service->recordReceipt($invoice, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Receipt recorded',
            'data' => (new SchoolFeeInvoiceResource($invoice))->resolve(),
        ]);
    }

    public function cancel(string $id): JsonResponse
    {
        $invoice = SchoolFeeInvoice::query()->findOrFail($id);
        $invoice = $this->service->cancel($invoice);

        return response()->json([
            'success' => true,
            'message' => 'Invoice cancelled',
            'data' => (new SchoolFeeInvoiceResource($invoice))->resolve(),
        ]);
    }
}
