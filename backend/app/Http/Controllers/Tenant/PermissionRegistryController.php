<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Services\AccessControl\PermissionRegistry;
use Illuminate\Http\JsonResponse;

/**
 * Exposes the canonical permission registry (grouped by domain) for the
 * permission management UI. Gated by `permission:permissions:view`.
 *
 * @see PermissionRegistry
 */
class PermissionRegistryController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => PermissionRegistry::grouped(),
        ]);
    }
}
