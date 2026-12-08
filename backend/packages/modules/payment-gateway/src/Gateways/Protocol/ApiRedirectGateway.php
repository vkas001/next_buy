<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Gateways\Protocol;

use Ibiz\Modules\PaymentGateway\Contracts\PaymentGateway;
use Ibiz\Modules\PaymentGateway\Data\CheckoutUrl;
use Ibiz\Modules\PaymentGateway\Data\MobileSession;
use Ibiz\Modules\PaymentGateway\Data\PaymentCallback;
use Ibiz\Modules\PaymentGateway\Data\PaymentRequest;
use Ibiz\Modules\PaymentGateway\Data\PaymentResult;
use Ibiz\Modules\PaymentGateway\Data\RefundResult;
use Ibiz\Modules\PaymentGateway\Exceptions\AmountMismatchException;
use Ibiz\Modules\PaymentGateway\Models\GatewayDefinition;
use Ibiz\Modules\PaymentGateway\Services\SignatureService;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Generic handler for API-redirect gateways (Khalti, IME Pay, Stripe, etc.).
 *
 * Flow: API POST → redirect URL → callback with signature → lookup to verify.
 * All behavior is driven by the GatewayDefinition config row.
 */
class ApiRedirectGateway implements PaymentGateway
{
    public function __construct(
        private readonly GatewayDefinition $definition,
        private readonly array $credentials,
        private readonly SignatureService $signatureService,
    ) {}

    public function createCheckout(PaymentRequest $request): CheckoutUrl
    {
        $payload = $this->buildCheckoutPayload($request);

        // Add signature if required
        if ($this->definition->signature_algorithm === 'hmac_sha256') {
            $signedFields = $this->extractSignedFields($payload);
            $payload['signature'] = $this->signatureService->signHmacSha256(
                $signedFields,
                $this->credentials['secret_key'],
                $this->definition->signature_input_format,
            );
        }

        $response = $this->httpClient()
            ->post($this->expandUrl($this->definition->checkout_url_template), $payload)
            ->json();

        $gatewayIntentId = $response['pidx'] ?? $response['token'] ?? $response['session_id'] ?? null;

        return new CheckoutUrl(
            url: $response['payment_url'] ?? $response['redirect_url'] ?? null,
            method: 'GET',
            gatewayReference: $request->idempotencyKey,
            gatewayIntentId: $gatewayIntentId,
        );
    }

    public function callback(PaymentCallback $request): PaymentCallback
    {
        // Verify callback signature
        if ($this->definition->signature_algorithm === 'hmac_sha256') {
            $callbackFields = $this->extractCallbackSignedFields($request->rawData);
            $expectedSignature = $request->rawData['signature'] ?? '';

            $this->signatureService->verifyHmacSha256(
                $callbackFields,
                $this->credentials['secret_key'],
                $expectedSignature,
                $this->definition->signature_input_format,
            );
        }

        // If the gateway has a verify/lookup endpoint, call it for authoritative status
        if ($this->definition->verify_url_template) {
            return $this->lookupAndMap($request);
        }

        // Otherwise map the callback fields directly
        return $this->mapCallbackToResult($request);
    }

    public function verify(PaymentCallback $request): PaymentCallback
    {
        return $this->lookupAndMap($request);
    }

    public function refund(PaymentResult $payment, float $amount): RefundResult
    {
        $urlTemplate = $this->definition->refund_url_template;
        if (! $urlTemplate) {
            return new RefundResult(success: false, failureReason: 'Refund not supported for this gateway');
        }

        $url = str_replace(
            ['{transaction_id}', '{amount}'],
            [$payment->gatewayTransactionId, (string) $amount],
            $urlTemplate,
        );

        $response = $this->httpClient()->post($url, [
            'amount' => $amount,
        ]);

        $data = $response->json();

        return new RefundResult(
            success: ($data['status'] ?? '') === 'Completed' || ($response->successful()),
            gatewayRefundId: $data['refund_id'] ?? null,
            failureReason: $data['message'] ?? null,
            rawData: $data ?? [],
        );
    }

    public function createMobileSession(PaymentRequest $request): MobileSession
    {
        $payload = $this->buildCheckoutPayload($request);
        $payload['mobile'] = true;

        $response = $this->httpClient()
            ->post($this->expandUrl($this->definition->checkout_url_template), $payload)
            ->json();

        return new MobileSession(
            sessionId: $response['session_id'] ?? $response['pidx'] ?? null,
            paymentUrl: $response['payment_url'] ?? null,
            intentId: $response['token'] ?? null,
        );
    }

    private function lookupAndMap(PaymentCallback $request): PaymentCallback
    {
        $lookupPayload = $this->buildVerifyPayload($request);

        $response = $this->httpClient()
            ->post($this->expandUrl($this->definition->verify_url_template), $lookupPayload)
            ->json();

        $statusMapping = $this->definition->status_mapping ?? [];
        $rawStatus = $response['status'] ?? '';

        $rawAmount = $response['total_amount'] ?? $response['amount'] ?? null;
        $amount = $rawAmount === null
            ? null
            : $this->signatureService->parseGatewayAmount($rawAmount, $this->definition->amount_divisor);

        $this->assertAmountMatches($request->amount, $amount);

        return new PaymentCallback(
            gatewayReference: $request->gatewayReference ?? $response['purchase_order_id'] ?? $response['transaction_uuid'] ?? null,
            gatewayIntentId: $response['pidx'] ?? $response['token'] ?? $request->gatewayIntentId,
            gatewayTransactionId: $response['transaction_id'] ?? $response['ref_id'] ?? null,
            amount: $amount,
            status: $statusMapping[$rawStatus] ?? $rawStatus,
            rawStatus: $rawStatus,
            rawData: $response ?? [],
            verified: ($statusMapping[$rawStatus] ?? '') === 'completed',
        );
    }

    private function mapCallbackToResult(PaymentCallback $request): PaymentCallback
    {
        $statusMapping = $this->definition->status_mapping ?? [];
        $rawStatus = $request->rawData['status'] ?? '';

        $rawAmount = $request->rawData['total_amount'] ?? $request->rawData['amount'] ?? null;
        $amount = $rawAmount === null
            ? $request->amount
            : $this->signatureService->parseGatewayAmount($rawAmount, $this->definition->amount_divisor);

        $this->assertAmountMatches($request->amount, $amount);

        return new PaymentCallback(
            gatewayReference: $request->gatewayReference,
            gatewayIntentId: $request->gatewayIntentId,
            gatewayTransactionId: $request->gatewayTransactionId,
            amount: $amount,
            status: $statusMapping[$rawStatus] ?? $rawStatus,
            rawStatus: $rawStatus,
            rawData: $request->rawData,
            verified: ($statusMapping[$rawStatus] ?? '') === 'completed',
        );
    }

    /**
     * Cross-check the gateway-reported amount against the intent amount (R56).
     *
     * @throws AmountMismatchException
     */
    private function assertAmountMatches(?int $expected, ?int $received): void
    {
        if ($expected === null || $expected <= 0 || $received === null) {
            return;
        }

        if ($expected !== $received) {
            throw new AmountMismatchException($expected, $received);
        }
    }

    private function buildCheckoutPayload(PaymentRequest $request): array
    {
        $fields = $this->definition->checkout_fields ?? [];
        $payload = [];

        foreach ($fields as $field) {
            $ourField = $field['our_field'] ?? '';
            $gwField = $field['gateway_field'] ?? '';

            if ($field['from_credential'] ?? false) {
                $value = $this->credentials[$field['from_credential']] ?? '';
            } else {
                $value = match ($ourField) {
                    'amount' => $this->signatureService->formatGatewayAmount($request->amount, $this->definition->amount_divisor),
                    'total_amount' => $this->signatureService->formatGatewayAmount($request->amount, $this->definition->amount_divisor),
                    'idempotency_key' => $request->idempotencyKey,
                    'description' => $request->description ?? '',
                    'return_url' => $request->returnUrl ?? '',
                    'failure_url' => $request->failureUrl ?? '',
                    'website_url' => $request->websiteUrl ?? '',
                    'customer_name' => $request->customerName ?? '',
                    'customer_email' => $request->customerEmail ?? '',
                    'customer_phone' => $request->customerPhone ?? '',
                    'currency' => $request->currency,
                    default => $request->extra[$ourField] ?? ($field['default'] ?? ''),
                };
            }

            if (empty($value) && ($field['required'] ?? false)) {
                throw new \RuntimeException("Required field [{$ourField}] is empty for gateway [{$this->definition->key}].");
            }

            $payload[$gwField] = $value;
        }

        return $payload;
    }

    private function buildVerifyPayload(PaymentCallback $request): array
    {
        $fields = $this->definition->verify_fields ?? [];
        $payload = [];

        foreach ($fields as $field) {
            $ourField = $field['our_field'] ?? '';
            $gwField = $field['gateway_field'] ?? '';

            if ($field['from_credential'] ?? false) {
                $value = $this->credentials[$field['from_credential']] ?? '';
            } else {
                $value = match ($ourField) {
                    'pidx' => $request->gatewayIntentId ?? '',
                    'gateway_reference', 'idempotency_key' => $request->gatewayReference ?? '',
                    'amount' => $this->signatureService->formatGatewayAmount((int) ($request->amount ?? 0), $this->definition->amount_divisor),
                    'product_code' => $this->credentials['product_code'] ?? $request->productCode ?? '',
                    default => $request->rawData[$ourField] ?? '',
                };
            }

            $payload[$gwField] = $value;
        }

        return $payload;
    }

    private function extractSignedFields(array $payload): array
    {
        $fields = $this->definition->checkout_fields ?? [];
        $signed = [];

        foreach ($fields as $field) {
            if ($field['signed'] ?? false) {
                $gwField = $field['gateway_field'] ?? '';
                $signed[$gwField] = (string) ($payload[$gwField] ?? '');
            }
        }

        return $signed;
    }

    private function extractCallbackSignedFields(array $data): array
    {
        $fields = $this->definition->callback_fields ?? [];
        $signed = [];

        foreach ($fields as $field) {
            if ($field['signed'] ?? false) {
                $gwField = $field['gateway_field'] ?? '';
                $signed[$gwField] = (string) ($data[$gwField] ?? '');
            }
        }

        return $signed;
    }

    private function httpClient(): PendingRequest
    {
        $request = Http::timeout(30);

        $authHeader = $this->definition->auth_header_template;
        if ($authHeader) {
            $headerValue = str_replace(
                ['{secret_key}', '{token}'],
                [$this->credentials['secret_key'] ?? '', $this->credentials['token'] ?? ''],
                $authHeader,
            );
            $request->withHeaders(['Authorization' => $headerValue]);
        }

        return $request->acceptJson();
    }

    private function expandUrl(?string $template): ?string
    {
        if ($template === null) {
            return null;
        }

        return str_replace(
            ['{base_url}'],
            [$this->credentials['base_url'] ?? 'https://dev.khalti.com'],
            $template,
        );
    }
}
