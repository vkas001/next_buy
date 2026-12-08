<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Module discovery endpoint (plan H1).
 *
 * Returns the module's identity plus the caller's granted `hrm:` permissions,
 * so the HRM web app can render only the areas the user can access without a
 * second round-trip.
 */
class HrmMetaController extends Controller
{
    /**
     * Feature codes the module actually ships. Master data + employees are the
     * only implemented areas, so attendance/leave/payroll are not advertised
     * until they land (the module installs on `hrm:basic` alone).
     *
     * @var list<string>
     */
    private const FEATURES = ['hrm:basic'];

    public function show(Request $request): JsonResponse
    {
        $permissions = $request->user()
            ?->getAllPermissions()
            ->pluck('name')
            ->filter(fn (string $name): bool => str_starts_with($name, 'hrm:'))
            ->values()
            ->all() ?? [];

        return response()->json([
            'data' => [
                'module' => 'hrm',
                'version' => '1.0.0',
                'realm' => 'company',
                'features' => self::FEATURES,
                'permissions' => $permissions,
            ],
        ]);
    }
}
