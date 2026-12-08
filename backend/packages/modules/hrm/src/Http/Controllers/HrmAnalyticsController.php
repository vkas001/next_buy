<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Http\Controllers;

use Ibiz\Modules\Hrm\Services\HrmAnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Validator;

/**
 * Read-only HR analytics (plan §16 H13). Optional `from`/`to` bound the
 * attrition/absenteeism/payroll window; defaults to the current year to date.
 */
class HrmAnalyticsController extends Controller
{
    public function __construct(private readonly HrmAnalyticsService $analytics) {}

    public function index(Request $request): JsonResponse
    {
        $data = Validator::make($request->query(), [
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ])->validate();

        $from = $data['from'] ?? now()->startOfYear()->toDateString();
        $to = $data['to'] ?? now()->toDateString();

        return response()->json([
            'data' => $this->analytics->summary($from, $to),
        ]);
    }
}
