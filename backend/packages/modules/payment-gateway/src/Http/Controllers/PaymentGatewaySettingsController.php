<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Http\Controllers;

use Ibiz\Modules\PaymentGateway\Http\Requests\StorePaymentGatewaySettingsRequest;
use Ibiz\Modules\PaymentGateway\Http\Resources\GatewayDefinitionResource;
use Ibiz\Modules\PaymentGateway\Models\GatewayDefinition;
use Ibiz\Modules\PaymentGateway\Models\PaymentGatewaySetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Crypt;

class PaymentGatewaySettingsController extends Controller
{
    /**
     * List available active gateways (full definition shape).
     */
    public function listGateways(): JsonResponse
    {
        $gateways = GatewayDefinition::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        return response()->json(GatewayDefinitionResource::collection($gateways));
    }

    /**
     * Get the current gateway settings for the company.
     */
    public function index(): JsonResponse
    {
        $companyId = config('tenant.company_id');

        $settings = PaymentGatewaySetting::query()
            ->where('company_id', $companyId)
            ->get(['id', 'gateway_definition_key', 'is_active']);

        return response()->json($settings);
    }

    /**
     * Store or update gateway credentials for the company.
     */
    public function store(StorePaymentGatewaySettingsRequest $request): JsonResponse
    {
        $companyId = config('tenant.company_id');

        $setting = PaymentGatewaySetting::query()->updateOrCreate(
            [
                'company_id' => $companyId,
                'gateway_definition_key' => $request->input('gateway_definition_key'),
            ],
            [
                'encrypted_credentials' => Crypt::encrypt($request->input('credentials')),
                'is_active' => $request->boolean('is_active', true),
            ],
        );

        return response()->json($setting, 201);
    }

    /**
     * Delete gateway settings for the company.
     */
    public function destroy(string $gatewayKey): JsonResponse
    {
        $companyId = config('tenant.company_id');

        PaymentGatewaySetting::query()
            ->where('company_id', $companyId)
            ->where('gateway_definition_key', $gatewayKey)
            ->delete();

        return response()->json(null, 204);
    }
}
