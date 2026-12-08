<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Services\Central\SubscriptionInspector;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Central subscriptions — a derived read over tenant package state.
 * Mutations reuse the existing tenant endpoints (extend-expiration,
 * change-package, status) from the frontend service.
 */
class SubscriptionController extends Controller
{
    public function index(Request $request, SubscriptionInspector $inspector): JsonResponse
    {
        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $page = max((int) $request->input('page', 1), 1);

        $result = $inspector->list(
            $request->input('search'),
            $request->input('status'),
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
