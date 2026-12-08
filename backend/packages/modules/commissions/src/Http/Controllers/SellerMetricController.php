<?php

declare(strict_types=1);

namespace Ibiz\Modules\Commissions\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Commissions\Services\CommissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Company-tier per-seller metrics: sales total, average basket and the
 * projected commission total per seller.
 */
class SellerMetricController extends Controller
{
    public function __construct(private readonly CommissionService $service) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $this->service->sellerMetrics(
                $validated['from'] ?? null,
                $validated['to'] ?? null,
            ),
        ]);
    }
}
