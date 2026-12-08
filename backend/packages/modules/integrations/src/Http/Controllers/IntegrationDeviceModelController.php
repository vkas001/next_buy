<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Http\Controllers;

use Ibiz\Modules\Integrations\Http\Resources\IntegrationDeviceModelResource;
use Ibiz\Modules\Integrations\Services\IntegrationDeviceModelCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Read-only device-model catalog for the device registration form. A user picks
 * a provider first, then a model from that provider's catalog — some provider
 * APIs are model/version specific, so the model's advertised capabilities gate
 * which actions the UI offers.
 */
class IntegrationDeviceModelController extends Controller
{
    public function index(Request $request, IntegrationDeviceModelCatalog $catalog): JsonResponse
    {
        $definitionKey = trim((string) $request->input('definition_key'));

        if ($definitionKey === '') {
            return response()->json(['success' => true, 'data' => []]);
        }

        $models = $catalog->forDefinition($definitionKey);

        return response()->json([
            'success' => true,
            'data' => IntegrationDeviceModelResource::collection($models)->resolve(),
        ]);
    }
}
