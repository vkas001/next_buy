<?php

declare(strict_types=1);

namespace Ibiz\Modules\Pharmacy\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Pharmacy\Http\Resources\PharmBatchResource;
use Ibiz\Modules\Pharmacy\Http\Resources\PharmControlledDispenseResource;
use Ibiz\Modules\Pharmacy\Services\PharmacyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Company-tier pharmacy reports: the near-expiry worklist and the controlled
 * substance dispense register. Read-only projections over PharmacyService.
 */
class PharmReportController extends Controller
{
    public function __construct(private readonly PharmacyService $service) {}

    public function expiry(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'within_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ]);

        $withinDays = (int) ($validated['within_days'] ?? 90);

        return response()->json([
            'success' => true,
            'data' => PharmBatchResource::collection($this->service->expiringBatches($withinDays))->resolve(),
        ]);
    }

    public function controlled(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $from = (string) ($validated['from'] ?? now()->subDays(30)->toDateString());
        $to = (string) ($validated['to'] ?? now()->toDateString());

        return response()->json([
            'success' => true,
            'data' => PharmControlledDispenseResource::collection($this->service->controlledRegister($from, $to))->resolve(),
        ]);
    }
}
