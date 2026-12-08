<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Http\Controllers;

use App\Models\Tenant;
use App\Services\Tenancy\CompanyDatabaseManager;
use Ibiz\Modules\PaymentGateway\Data\PaymentCallback as PaymentCallbackData;
use Ibiz\Modules\PaymentGateway\Events\PaymentCaptured;
use Ibiz\Modules\PaymentGateway\Events\PaymentFailed;
use Ibiz\Modules\PaymentGateway\Models\GatewayDefinition;
use Ibiz\Modules\PaymentGateway\Models\PaymentGatewayReference;
use Ibiz\Modules\PaymentGateway\Models\PaymentIntent;
use Ibiz\Modules\PaymentGateway\Services\GatewayRegistry;
use Ibiz\Modules\PaymentGateway\Services\GatewayResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;

/**
 * Auth-exempt callback controller — resolves the payment intent via the
 * central payment_gateway_references index, instantiates the correct protocol
 * handler, verifies the payment, and dispatches events.
 */
class PaymentCallbackController extends Controller
{
    public function __construct(
        private readonly GatewayRegistry $gatewayRegistry,
        private readonly GatewayResolver $gatewayResolver,
        private readonly CompanyDatabaseManager $companyDbManager,
    ) {}

    /**
     * Handle a callback from any gateway.
     *
     * @param  string  $gateway  Gateway key (khalti, esewa, connectips).
     */
    public function handle(string $gateway, Request $request): JsonResponse
    {
        try {
            // Collect callback data from request
            $rawData = $request->query();
            if ($request->isMethod('POST')) {
                $rawData = array_merge($rawData, $request->input());
            }

            // Extract gateway reference based on gateway
            $gatewayReference = $this->extractReference($gateway, $rawData);

            if (! $gatewayReference) {
                Log::warning('PaymentCallback: missing gateway reference.', ['gateway' => $gateway, 'data' => $rawData]);

                return response()->json(['message' => 'Missing gateway reference.'], 400);
            }

            // Look up the intent via central index
            $reference = PaymentGatewayReference::query()
                ->where('gateway_definition_key', $gateway)
                ->where('gateway_reference', $gatewayReference)
                ->first();

            if (! $reference) {
                Log::warning('PaymentCallback: unknown reference.', ['gateway' => $gateway, 'reference' => $gatewayReference]);

                return response()->json(['message' => 'Unknown payment reference.'], 404);
            }

            // Initialize tenancy for the tenant so we can load the intent
            $tenant = Tenant::find($reference->tenant_id);
            if (! $tenant) {
                return response()->json(['message' => 'Tenant not found.'], 404);
            }

            tenancy()->initialize($tenant);

            // For company-scoped intents, set the company connection
            if ($reference->intent_connection === 'company' && $reference->company_id) {
                $this->companyDbManager->setCompanyConnection($reference->company_id, $reference->tenant_id);
            }

            // Load the intent on the correct connection
            $intent = PaymentIntent::on($reference->intent_connection)
                ->find($reference->intent_id);

            if (! $intent) {
                return response()->json(['message' => 'Payment intent not found.'], 404);
            }

            if ($intent->isFinal()) {
                return response()->json(['message' => 'Payment already finalized.', 'intent_id' => $intent->id]);
            }

            // Resolve gateway definition + credentials + handler
            $definition = GatewayDefinition::query()->where('key', $gateway)->firstOrFail();
            $credentials = $this->gatewayResolver->forRealm(
                $reference->scope,
                $gateway,
                $reference->company_id,
            );

            $handler = $this->gatewayRegistry->resolve($definition, $credentials);

            // Build callback request DTO. The expected amount is server-authoritative
            // (the intent), never the raw gateway field — the handler converts and
            // cross-checks the gateway amount against it (R56).
            $callbackData = new PaymentCallbackData(
                gatewayReference: $gatewayReference,
                gatewayIntentId: $rawData['pidx'] ?? $rawData['token'] ?? $intent->gateway_intent_id,
                gatewayTransactionId: $rawData['transaction_id'] ?? $rawData['transaction_code'] ?? null,
                amount: (int) $intent->amount,
                rawStatus: $rawData['status'] ?? null,
                rawData: $rawData,
            );

            // Process the callback
            $result = $handler->callback($callbackData);

            if ($result->verified && $result->status === 'completed') {
                $intent->markCaptured(
                    gatewayTransactionId: $result->gatewayTransactionId ?? $intent->gateway_transaction_id,
                    callbackResponse: $result->rawData,
                );

                PaymentCaptured::dispatch(
                    $intent->id,
                    $intent->scope,
                    $intent->company_id,
                    $intent->tenant_id,
                    $intent->payable_id,
                    $intent->payable_type,
                    $intent->gateway_reference,
                    $intent->gateway_transaction_id,
                );

                Log::info('PaymentCallback: payment captured.', [
                    'intent_id' => $intent->id,
                    'gateway' => $gateway,
                    'reference' => $gatewayReference,
                ]);
            } else {
                $intent->markFailed($result->failureReason ?? 'Payment failed');
                PaymentFailed::dispatch($intent->id, $intent->failure_reason, $intent->gateway_reference);
            }

            return response()->json([
                'success' => $result->verified,
                'status' => $result->status,
                'intent_id' => $intent->id,
            ]);
        } catch (\Throwable $e) {
            Log::error('PaymentCallback: error.', [
                'gateway' => $gateway,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['message' => 'Callback processing failed.'], 500);
        }
    }

    /**
     * Extract the gateway reference from callback data based on gateway type.
     */
    private function extractReference(string $gateway, array $data): ?string
    {
        return match ($gateway) {
            'khalti' => $data['purchase_order_id'] ?? null,
            'esewa' => $data['transaction_uuid'] ?? null,
            'connectips' => $data['TXNID'] ?? $data['REFERENCEID'] ?? null,
            default => $data['reference'] ?? $data['transaction_uuid'] ?? $data['purchase_order_id'] ?? null,
        };
    }
}
