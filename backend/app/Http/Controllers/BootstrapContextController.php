<?php

namespace App\Http\Controllers;

use App\Services\Tenancy\HostResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public boot context: tells the frontend which realm it is being served on
 * (central / tenant / company), resolved from the `X-Tenant` header that the
 * SPA sends (its own hostname). On an unbound host the frontend renders a
 * neutral "workspace unavailable" state instead of a login screen.
 */
class BootstrapContextController extends Controller
{
    public function __invoke(Request $request, HostResolver $hostResolver): JsonResponse
    {
        $resolved = $hostResolver->resolve($request->header('X-Tenant'));

        $data = [
            'realm' => $resolved['realm'],
        ];

        if (in_array($resolved['realm'], ['tenant', 'company'], true)) {
            $data['tenant_id'] = $resolved['tenant']?->id;
            $data['tenant_name'] = $resolved['tenant']?->name;
        }

        if ($resolved['realm'] === 'company') {
            $data['company_id'] = $resolved['company_id'];
        }

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }
}
