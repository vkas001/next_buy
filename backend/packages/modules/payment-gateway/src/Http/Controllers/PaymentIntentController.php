<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Http\Controllers;

use Ibiz\Modules\PaymentGateway\Data\PaymentCallback as PaymentCallbackData;
use Ibiz\Modules\PaymentGateway\Data\PaymentRequest;
use Ibiz\Modules\PaymentGateway\Data\PaymentResult;
use Ibiz\Modules\PaymentGateway\Events\PaymentCaptured;
use Ibiz\Modules\PaymentGateway\Events\PaymentFailed;
use Ibiz\Modules\PaymentGateway\Http\Requests\CreatePaymentIntentRequest;
use Ibiz\Modules\PaymentGateway\Http\Requests\RefundPaymentIntentRequest;
use Ibiz\Modules\PaymentGateway\Http\Resources\PaymentIntentResource;
use Ibiz\Modules\PaymentGateway\Models\GatewayDefinition;
use Ibiz\Modules\PaymentGateway\Models\PaymentGatewayReference;
use Ibiz\Modules\PaymentGateway\Models\PaymentIntent;
use Ibiz\Modules\PaymentGateway\Models\PaymentRefund;
use Ibiz\Modules\PaymentGateway\Services\GatewayRegistry;
use Ibiz\Modules\PaymentGateway\Services\GatewayResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;

class PaymentIntentController extends Controller
{
    public function __construct(
        private readonly GatewayRegistry $gatewayRegistry,
        private readonly GatewayResolver $gatewayResolver,
    ) {}

    /**
     * Create a new payment intent and return the checkout URL (or null for manual gateways).
     */
    public function store(CreatePaymentIntentRequest $request): JsonResponse
    {
        $gatewayKey = $request->input('gateway');
        $definition = GatewayDefinition::query()->where('key', $gatewayKey)->where('is_active', true)->firstOrFail();

        $tenantId = tenant('id');
        $companyId = config('tenant.company_id');

        $scope = $companyId ? 'company' : 'tenant';

        $idempotencyKey = Str::uuid()->toString();
        $amount = $request->integer('amount');

        // Build payment request DTO
        $paymentRequest = new PaymentRequest(
            idempotencyKey: $idempotencyKey,
            amount: $amount,
            currency: $request->input('currency', 'NPR'),
            description: $request->input('description'),
            returnUrl: $request->input('return_url'),
            failureUrl: $request->input('failure_url'),
            customerName: $request->input('customer_name'),
            customerEmail: $request->input('customer_email'),
            customerPhone: $request->input('customer_phone'),
        );

        // Resolve credentials (manual gateways need none)
        $credentials = $definition->protocol === 'manual'
            ? []
            : $this->gatewayResolver->forRealm($scope, $gatewayKey, $companyId);

        // Get handler
        $handler = $this->gatewayRegistry->resolve($definition, $credentials);

        // Create checkout session
        $checkout = $handler->createCheckout($paymentRequest);

        // Create the payment intent record
        $intent = PaymentIntent::query()->create([
            'scope' => $scope,
            'company_id' => $companyId,
            'tenant_id' => $tenantId,
            'branch_id' => config('tenant.branch_id'),
            'fiscal_year_id' => config('tenant.fiscal_year_id'),
            'payable_type' => $request->input('payable_type'),
            'payable_id' => $request->input('payable_id'),
            'payable_purpose' => $request->input('payable_purpose'),
            'gateway' => $gatewayKey,
            'gateway_definition_key' => $gatewayKey,
            'gateway_intent_id' => $checkout->gatewayIntentId,
            'gateway_reference' => $checkout->gatewayReference ?? $idempotencyKey,
            'amount' => $amount,
            'currency' => $request->input('currency', 'NPR'),
            'status' => PaymentIntent::STATUS_INITIATED,
            'idempotency_key' => $idempotencyKey,
            'created_by_user_id' => $request->user()?->id,
        ]);

        // Write central index for callback resolution
        PaymentGatewayReference::query()->create([
            'gateway_definition_key' => $gatewayKey,
            'gateway_reference' => $checkout->gatewayReference ?? $idempotencyKey,
            'scope' => $scope,
            'tenant_id' => $tenantId,
            'company_id' => $companyId,
            'intent_id' => $intent->id,
            'intent_connection' => $scope, // company or tenant
        ]);

        return response()->json([
            'intent' => new PaymentIntentResource($intent),
            'checkout_url' => $checkout->url,
            'checkout_method' => $checkout->method,
            'checkout_fields' => $checkout->fields,
            'mobile_session_id' => $checkout->mobileSessionId,
        ]);
    }

    /**
     * Show a payment intent.
     */
    public function show(int $intent): JsonResponse
    {
        $intent = PaymentIntent::query()->findOrFail($intent);

        return response()->json(new PaymentIntentResource($intent));
    }

    /**
     * Verify and finalize a payment intent (called after callback or for manual payment).
     */
    public function verify(int $intent): JsonResponse
    {
        $intent = PaymentIntent::query()->findOrFail($intent);

        if ($intent->isFinal()) {
            return response()->json([
                'message' => 'Payment intent already finalized.',
                'intent' => new PaymentIntentResource($intent),
            ]);
        }

        $definition = GatewayDefinition::query()->where('key', $intent->gateway_definition_key)->firstOrFail();
        $credentials = $definition->protocol === 'manual'
            ? []
            : $this->gatewayResolver->forRealm($intent->scope, $intent->gateway_definition_key, $intent->company_id);
        $handler = $this->gatewayRegistry->resolve($definition, $credentials);

        $callbackData = new PaymentCallbackData(
            gatewayReference: $intent->gateway_reference,
            gatewayIntentId: $intent->gateway_intent_id,
            amount: $intent->amount,
            rawData: [],
        );

        $result = $handler->verify($callbackData);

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
        } else {
            $intent->markFailed($result->failureReason ?? 'Payment verification failed');
            PaymentFailed::dispatch($intent->id, $intent->failure_reason, $intent->gateway_reference);
        }

        return response()->json(new PaymentIntentResource($intent->fresh()));
    }

    /**
     * Refund a captured payment intent.
     */
    public function refund(int $intent, RefundPaymentIntentRequest $request): JsonResponse
    {
        $intent = PaymentIntent::query()->findOrFail($intent);

        if (! $intent->isSuccessful()) {
            return response()->json(['message' => 'Payment is not in a refundable state.'], 422);
        }

        $amount = (int) $request->input('amount');
        $maxRefundable = ($intent->captured_amount ?? $intent->amount) - $intent->refunded_amount;

        if ($amount > $maxRefundable) {
            return response()->json(['message' => 'Amount exceeds refundable balance.'], 422);
        }

        $definition = GatewayDefinition::query()->where('key', $intent->gateway_definition_key)->firstOrFail();
        $credentials = $definition->protocol === 'manual'
            ? []
            : $this->gatewayResolver->forRealm($intent->scope, $intent->gateway_definition_key, $intent->company_id);
        $handler = $this->gatewayRegistry->resolve($definition, $credentials);

        $paymentResult = new PaymentResult(
            gatewayReference: $intent->gateway_reference,
            gatewayTransactionId: $intent->gateway_transaction_id,
            amount: $intent->amount,
            status: $intent->status,
        );

        $refundResult = $handler->refund($paymentResult, $amount);

        $refund = PaymentRefund::query()->create([
            'payment_intent_id' => $intent->id,
            'company_id' => $intent->company_id,
            'gateway_definition_key' => $intent->gateway_definition_key,
            'gateway_reference' => $intent->gateway_reference,
            'gateway_refund_id' => $refundResult->gatewayRefundId,
            'amount' => $amount,
            'reason' => $request->input('reason'),
            'status' => $refundResult->success ? 'completed' : 'failed',
            'failure_reason' => $refundResult->failureReason,
            'gateway_response' => $refundResult->rawData,
            'created_by_user_id' => $request->user()?->id,
        ]);

        $intent->increment('refunded_amount', $amount);
        $newRefunded = $intent->fresh()->refunded_amount;

        $intent->status = $newRefunded >= ($intent->captured_amount ?? $intent->amount)
            ? PaymentIntent::STATUS_REFUNDED
            : PaymentIntent::STATUS_PARTIALLY_REFUNDED;
        $intent->save();

        return response()->json([
            'refund' => $refund,
            'intent' => new PaymentIntentResource($intent->fresh()),
        ]);
    }
}
