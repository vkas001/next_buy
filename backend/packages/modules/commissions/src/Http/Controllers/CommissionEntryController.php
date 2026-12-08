<?php

declare(strict_types=1);

namespace Ibiz\Modules\Commissions\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Commissions\Http\Resources\CommissionEntryResource;
use Ibiz\Modules\Commissions\Models\CommissionEntry;
use Ibiz\Modules\Commissions\Services\CommissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Company-tier commission entries: the read-only projection derived from posted
 * sales, plus a backfill `generate` action (idempotent).
 */
class CommissionEntryController extends Controller
{
    public function __construct(private readonly CommissionService $service) {}

    public function index(Request $request): JsonResponse
    {
        $query = CommissionEntry::query();

        if ($request->filled('employee_id')) {
            $query->where('employee_id', (int) $request->input('employee_id'));
        }

        if ($request->filled('sales_document_id')) {
            $query->where('sales_document_id', (int) $request->input('sales_document_id'));
        }

        if ($request->filled('from')) {
            $query->whereDate('document_date', '>=', (string) $request->input('from'));
        }

        if ($request->filled('to')) {
            $query->whereDate('document_date', '<=', (string) $request->input('to'));
        }

        $query->orderByDesc('document_date')->orderByDesc('id');

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return response()->json([
            'success' => true,
            'data' => CommissionEntryResource::collection($query->paginate($perPage))->resolve(),
        ]);
    }

    public function generate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $count = $this->service->generate(
            $validated['from'] ?? null,
            $validated['to'] ?? null,
        );

        return response()->json([
            'success' => true,
            'message' => 'Commission entries generated successfully',
            'data' => ['generated' => $count],
        ]);
    }
}
