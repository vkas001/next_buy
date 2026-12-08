<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Http\Controllers;

use Ibiz\Modules\PaymentGateway\Http\Resources\GatewayDefinitionResource;
use Ibiz\Modules\PaymentGateway\Models\CentralPaymentGatewaySetting;
use Ibiz\Modules\PaymentGateway\Models\GatewayDefinition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Crypt;

class CentralPaymentGatewayController extends Controller
{
    /**
     * List all gateway definitions (for central admin).
     */
    public function index(): JsonResponse
    {
        $gateways = GatewayDefinition::query()
            ->orderBy('sort_order')
            ->get();

        return response()->json(GatewayDefinitionResource::collection($gateways));
    }

    /**
     * Get the central platform credentials for a gateway.
     */
    public function show(string $gatewayKey): JsonResponse
    {
        $definition = GatewayDefinition::query()->where('key', $gatewayKey)->firstOrFail();
        $setting = CentralPaymentGatewaySetting::query()
            ->where('gateway_definition_key', $gatewayKey)
            ->first();

        return response()->json([
            'definition' => new GatewayDefinitionResource($definition),
            'settings' => $setting ? [
                'gateway_definition_key' => $setting->gateway_definition_key,
                'is_active' => $setting->is_active,
                'has_credentials' => ! empty($setting->encrypted_credentials),
            ] : null,
        ]);
    }

    /**
     * Update central platform credentials for a gateway.
     */
    public function update(string $gatewayKey, Request $request): JsonResponse
    {
        $request->validate([
            'credentials' => ['required', 'array'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $setting = CentralPaymentGatewaySetting::query()->updateOrCreate(
            ['gateway_definition_key' => $gatewayKey],
            [
                'encrypted_credentials' => Crypt::encrypt($request->input('credentials')),
                'is_active' => $request->boolean('is_active', true),
            ],
        );

        return response()->json($setting);
    }
}
