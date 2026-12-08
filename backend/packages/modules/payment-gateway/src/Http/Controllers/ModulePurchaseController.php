<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Http\Controllers;

use App\Models\AppModule;
use Ibiz\Modules\PaymentGateway\Data\PaymentRequest;
use Ibiz\Modules\PaymentGateway\Http\Requests\PurchaseModuleRequest;
use Ibiz\Modules\PaymentGateway\Http\Resources\PaymentIntentResource;
use Ibiz\Modules\PaymentGateway\Models\AppModulePlan;
use Ibiz\Modules\PaymentGateway\Models\AppModulePurchase;
use Ibiz\Modules\PaymentGateway\Models\GatewayDefinition;
use Ibiz\Modules\PaymentGateway\Models\PaymentGatewayReference;
use Ibiz\Modules\PaymentGateway\Models\PaymentIntent;
use Ibiz\Modules\PaymentGateway\Services\GatewayRegistry;
use Ibiz\Modules\PaymentGateway\Services\GatewayResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;

class ModulePurchaseController extends Controller
{
    public function __construct(
        private readonly GatewayRegistry $gatewayRegistry,
        private readonly GatewayResolver $gatewayResolver,
    ) {}

    /**
     * List paid modules with their pricing plans.
     */
    public function catalog(): JsonResponse
    {
        $modules = AppModule::query()
            ->where('is_paid', true)
            ->where('is_active', true)
            ->ordered()
            ->get()
            ->map(function (AppModule $module) {
                $plans = AppModulePlan::query()
                    ->where('app_module_id', $module->id)
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->get(['id', 'name', 'billing_cycle', 'price', 'sort_order']);

                return [
                    'id' => $module->id,
                    'key' => $module->key,
                    'display_name' => $module->display_name,
                    'icon' => $module->icon,
                    'description' => $module->display_name, // placeholder
                    'pricing_model' => $module->pricing_model,
                    'plans' => $plans,
                ];
            });

        return response()->json($modules);
    }

    /**
     * Initiate a module purchase for the tenant.
     */
    public function purchase(int $module, PurchaseModuleRequest $request): JsonResponse
    {
        $tenantId = tenant('id');
        $gatewayKey = $request->input('gateway');
        $planId = (int) $request->input('app_module_plan_id');

        $module = AppModule::query()->where('is_paid', true)->findOrFail($module);
        $plan = AppModulePlan::query()->where('id', $planId)->where('app_module_id', $module->id)->where('is_active', true)->firstOrFail();
        $definition = GatewayDefinition::query()->where('key', $gatewayKey)->where('is_active', true)->firstOrFail();

        $idempotencyKey = Str::uuid()->toString();

        // Build payment request — server-authoritative amount from plan price
        $paymentRequest = new PaymentRequest(
            idempotencyKey: $idempotencyKey,
            amount: $plan->price, // Server-authoritative — never client-supplied
            currency: 'NPR',
            description: "Purchase {$module->display_name} ({$plan->name})",
            returnUrl: $request->input('return_url'),
            failureUrl: $request->input('failure_url'),
        );

        // Resolve CENTRAL credentials for tenant-realm payments
        $credentials = $this->gatewayResolver->forRealm('tenant', $gatewayKey);
        $handler = $this->gatewayRegistry->resolve($definition, $credentials);

        $checkout = $handler->createCheckout($paymentRequest);

        // Create payment intent in tenant DB
        $intent = PaymentIntent::query()->create([
            'scope' => 'tenant',
            'tenant_id' => $tenantId,
            'payable_type' => AppModule::class,
            'payable_id' => $module->id,
            'payable_purpose' => 'module_purchase',
            'gateway' => $gatewayKey,
            'gateway_definition_key' => $gatewayKey,
            'gateway_intent_id' => $checkout->gatewayIntentId,
            'gateway_reference' => $checkout->gatewayReference ?? $idempotencyKey,
            'amount' => $plan->price,
            'currency' => 'NPR',
            'status' => PaymentIntent::STATUS_INITIATED,
            'idempotency_key' => $idempotencyKey,
            'created_by_user_id' => $request->user()?->id,
        ]);

        // Write central index for callback resolution
        PaymentGatewayReference::query()->create([
            'gateway_definition_key' => $gatewayKey,
            'gateway_reference' => $checkout->gatewayReference ?? $idempotencyKey,
            'scope' => 'tenant',
            'tenant_id' => $tenantId,
            'company_id' => null,
            'intent_id' => $intent->id,
            'intent_connection' => 'tenant',
        ]);

        // Create pending purchase record
        $purchase = AppModulePurchase::query()->create([
            'tenant_id' => $tenantId,
            'app_module_id' => $module->id,
            'app_module_plan_id' => $plan->id,
            'payment_intent_id' => $intent->id,
            'gateway_definition_key' => $gatewayKey,
            'gateway_reference' => $checkout->gatewayReference ?? $idempotencyKey,
            'price' => $plan->price,
            'billing_cycle' => $plan->billing_cycle,
            'status' => 'pending',
        ]);

        return response()->json([
            'intent' => new PaymentIntentResource($intent),
            'purchase_id' => $purchase->id,
            'checkout_url' => $checkout->url,
            'checkout_method' => $checkout->method,
            'checkout_fields' => $checkout->fields,
        ]);
    }

    /**
     * Show a tenant payment intent.
     */
    public function intent(int $intent): JsonResponse
    {
        $tenantId = tenant('id');

        $intent = PaymentIntent::query()
            ->where('id', $intent)
            ->where('scope', 'tenant')
            ->where('tenant_id', $tenantId)
            ->firstOrFail();

        return response()->json(new PaymentIntentResource($intent));
    }

    /**
     * List the tenant's module purchases.
     */
    public function purchases(): JsonResponse
    {
        $tenantId = tenant('id');

        $purchases = AppModulePurchase::query()
            ->where('tenant_id', $tenantId)
            ->with('plan', 'module')
            ->orderByDesc('created_at')
            ->get();

        return response()->json($purchases);
    }

    /**
     * Renew a module purchase (creates a new payment intent).
     */
    public function renew(int $purchase, PurchaseModuleRequest $request): JsonResponse
    {
        $existing = AppModulePurchase::query()->findOrFail($purchase);

        // Re-purchase same module
        return $this->purchase($existing->app_module_id, $request);
    }
}
