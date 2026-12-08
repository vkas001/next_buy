<?php

declare(strict_types=1);

namespace Ibiz\Modules\Expenses\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Expenses\Http\Resources\ExpClaimResource;
use Ibiz\Modules\Expenses\Models\ExpClaim;
use Ibiz\Modules\Expenses\Services\ExpenseClaimService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Company-tier expense claims: create, list/show and drive the approval chain.
 * All money math and ledger posting live in ExpenseClaimService.
 */
class ExpClaimController extends Controller
{
    public function __construct(private readonly ExpenseClaimService $service) {}

    public function index(Request $request): JsonResponse
    {
        $query = ExpClaim::query()->with('lines');

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('employee_id')) {
            $query->where('employee_id', (int) $request->input('employee_id'));
        }

        $query->orderByDesc('id');

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return response()->json([
            'success' => true,
            'data' => ExpClaimResource::collection($query->paginate($perPage))->resolve(),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $claim = ExpClaim::query()->with('lines')->findOrFail($id);

        return response()->json(['success' => true, 'data' => (new ExpClaimResource($claim))->resolve()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['nullable', 'integer', 'min:1'],
            'category' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'receipts' => ['nullable', 'array'],
            'receipts.*' => ['string', 'max:255'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.description' => ['required', 'string', 'max:255'],
            'lines.*.category' => ['nullable', 'string', 'max:60'],
            'lines.*.amount_minor' => ['required', 'integer', 'min:1'],
            'lines.*.expense_date' => ['nullable', 'date'],
            'lines.*.receipt' => ['nullable', 'string', 'max:255'],
        ]);

        $claim = $this->service->create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Expense claim created successfully',
            'data' => (new ExpClaimResource($claim))->resolve(),
        ], 201);
    }

    public function submit(string $id): JsonResponse
    {
        $claim = $this->service->submit(ExpClaim::query()->findOrFail($id));

        return response()->json([
            'success' => true,
            'message' => 'Expense claim submitted successfully',
            'data' => (new ExpClaimResource($claim->load('lines')))->resolve(),
        ]);
    }

    public function approve(string $id): JsonResponse
    {
        $claim = $this->service->approve(ExpClaim::query()->findOrFail($id));

        return response()->json([
            'success' => true,
            'message' => 'Expense claim approved successfully',
            'data' => (new ExpClaimResource($claim->load('lines')))->resolve(),
        ]);
    }

    public function reject(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $claim = $this->service->reject(ExpClaim::query()->findOrFail($id), $validated['reason']);

        return response()->json([
            'success' => true,
            'message' => 'Expense claim rejected',
            'data' => (new ExpClaimResource($claim->load('lines')))->resolve(),
        ]);
    }

    public function pay(string $id): JsonResponse
    {
        $claim = $this->service->pay(ExpClaim::query()->findOrFail($id));

        return response()->json([
            'success' => true,
            'message' => 'Expense claim paid successfully',
            'data' => (new ExpClaimResource($claim->load('lines')))->resolve(),
        ]);
    }
}
