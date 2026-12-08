<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Http\Controllers;

use Ibiz\Modules\Hrm\Services\OrgChartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Reporting-line organisation chart (plan §16 H13).
 */
class OrgChartController extends Controller
{
    public function __construct(private readonly OrgChartService $orgChart) {}

    public function index(Request $request): JsonResponse
    {
        $tree = $this->orgChart->tree($request->only([
            'root_id',
            'branch_id',
            'department_id',
            'status',
        ]));

        return response()->json([
            'data' => [
                'roots' => $tree['roots'],
                'total' => $tree['total'],
                'generated_at' => now()->toIso8601String(),
            ],
        ]);
    }
}
