<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Purchase\Services\VendorPerformanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Read-only vendor performance metrics (lead time, fill rate, defect / return
 * ratio) aggregated from POs, GRNs and returns.
 */
class VendorPerformanceController extends Controller
{
    public function __construct(
        protected VendorPerformanceService $service
    ) {}

    public function index(Request $request): JsonResponse
    {
        $supplierId = $request->filled('supplier_id')
            ? $request->integer('supplier_id')
            : ($request->filled('supplier_account_id') ? $request->integer('supplier_account_id') : null);

        return response()->json(['data' => $this->service->summary($supplierId)]);
    }

    public function show(string $supplierAccountId): JsonResponse
    {
        $summary = $this->service->forSupplier((int) $supplierAccountId);

        if ($summary === null) {
            return response()->json([
                'success' => false,
                'message' => 'No vendor performance data for this supplier.',
            ], 404);
        }

        return response()->json(['data' => $summary]);
    }
}
