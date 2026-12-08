<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Http\Controllers;

use Ibiz\Modules\Integrations\Http\Resources\IntegrationIngestLogResource;
use Ibiz\Modules\Integrations\Models\IntegrationIngestLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class IntegrationIngestLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = IntegrationIngestLog::query();

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($deviceId = $request->input('device_id')) {
            $query->where('device_id', $deviceId);
        }

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $page = $query->orderByDesc('received_at')->orderByDesc('id')->paginate($perPage);

        return response()->json([
            'data' => IntegrationIngestLogResource::collection($page->items())->resolve(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }
}
