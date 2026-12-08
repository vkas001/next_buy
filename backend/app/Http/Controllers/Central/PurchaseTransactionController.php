<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Services\Central\PurchaseTransactionInspector;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Central purchase transactions — derived from real module purchases.
 */
class PurchaseTransactionController extends Controller
{
    public function index(Request $request, PurchaseTransactionInspector $inspector): JsonResponse
    {
        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $page = max((int) $request->input('page', 1), 1);

        $result = $inspector->list(
            $request->input('search'),
            $request->input('payment_status'),
            $request->input('transaction_type'),
            $request->input('payment_method'),
        );

        $items = array_slice($result['items'], ($page - 1) * $perPage, $perPage);

        return response()->json([
            'success' => true,
            'data' => $items,
            'meta' => [
                'current_page' => $page,
                'last_page' => max(1, (int) ceil($result['total'] / $perPage)),
                'per_page' => $perPage,
                'total' => $result['total'],
            ],
        ]);
    }
}
