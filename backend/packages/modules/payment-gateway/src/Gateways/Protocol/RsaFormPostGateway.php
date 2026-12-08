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
use Illuminate\Support\Facades\Http;

/**
 * Generic handler for ConnectIPS-style RSA form-POST gateways.
 *
 * The one protocol that requires a PFX certificate + RSA SHA256withRSA signing.
 * Everything else (URLs, fields, status mapping) is DB-driven.
 */
class RsaFormPostGateway implements PaymentGateway
{
    public function __construct(
        private readonly GatewayDefinition $definition,
        private readonly array $credentials,
        private readonly SignatureService $signatureService,
    ) {}

    public function createCheckout(PaymentRequest $request): CheckoutUrl
    {
        $fields = $this->buildFormFields($request);

        // Build the RSA-signed message string
        $message = $this->buildSignatureMessage($fields);

        $signature = $this->signatureService->signRsaSha256(
            $message,
            $this->credentials['credential_pfx_path'],
            $this->credentials['credential_pfx_pass'],
        );

        $fields['TOKEN'] = $signature;

        return new CheckoutUrl(
            url: $this->expandUrl($this->definition->checkout_url_template),
            method: 'POST',
            gatewayReference: $request->idempotencyKey,
            fields: $fields,
        );
    }

    public function callback(PaymentCallback $request): PaymentCallback
    {
        // ConnectIPS uses pull-based validation (no signed callback).
        // Call validatetxn to verify the payment.
        $verifyPayload = $this->buildVerifyPayload($request);

        $response = Http::withBasicAuth(
            $this->credentials['app_id'],
            $this->credentials['password'] ?? '',
        )->post($this->expandUrl($this->definition->verify_url_template), $verifyPayload);

        $data = $response->json();

        $statusMapping = $this->definition->status_mapping ?? [];
        $rawStatus = $data['status'] ?? '';

        $rawAmount = $data['txnAmt'] ?? null;
        $amount = $rawAmount === null
            ? null
            : $this->signatureService->parseGatewayAmount($rawAmount, $this->definition->amount_divisor);

        $this->assertAmountMatches($request->amount, $amount);

        return new PaymentCallback(
            gatewayReference: $request->gatewayReference,
            gatewayTransactionId: $data['txnId'] ?? $data['referenceId'] ?? null,
            amount: $amount,
            status: $statusMapping[$rawStatus] ?? $rawStatus,
            rawStatus: $rawStatus,
            rawData: $data ?? [],
            verified: ($statusMapping[$rawStatus] ?? '') === 'completed',
        );
    }

    public function verify(PaymentCallback $request): PaymentCallback
    {
        return $this->callback($request);
    }

    public function refund(PaymentResult $payment, float $amount): RefundResult
    {
        return new RefundResult(success: false, failureReason: 'Refunds not available via API for ConnectIPS. Use portal.');
    }

    public function createMobileSession(PaymentRequest $request): MobileSession
    {
        return new MobileSession;
    }

    private function buildFormFields(PaymentRequest $request): array
    {
        $fields = $this->definition->checkout_fields ?? [];
        $form = [];

        $txnId = strtoupper(substr($request->idempotencyKey, 0, 20));

        foreach ($fields as $field) {
            $ourField = $field['our_field'] ?? '';
            $gwField = $field['gateway_field'] ?? '';

            if ($field['from_credential'] ?? false) {
                $value = $this->credentials[$field['from_credential']] ?? '';
            } else {
                $value = match ($ourField) {
                    'amount' => $this->signatureService->formatGatewayAmount($request->amount, $this->definition->amount_divisor),
                    'idempotency_key' => $gwField === 'TXNID' ? $txnId : $request->idempotencyKey,
                    'date' => date('d-m-Y'),
                    'currency' => $field['default'] ?? 'NPR',
                    'description' => mb_substr($request->description ?? '', 0, 50),
                    default => $request->extra[$ourField] ?? $field['default'] ?? '',
                };
            }

            if (empty($value) && ($field['required'] ?? false)) {
                throw new \RuntimeException("Required field [{$ourField}] is empty for ConnectIPS.");
            }

            $form[$gwField] = (string) $value;
        }

        return $form;
    }

    private function buildSignatureMessage(array $fields): string
    {
        $parts = [];
        $checkoutFields = $this->definition->checkout_fields ?? [];

        foreach ($checkoutFields as $field) {
            if ($field['signed'] ?? false) {
                $gwField = $field['gateway_field'] ?? '';
                $value = $fields[$gwField] ?? '';
                $parts[] = "{$gwField}={$value}";
            }
        }

        // Append the constant fields from extra_config
        $extra = $this->definition->extra_config ?? [];
        $constantFields = $extra['signature_constant_fields'] ?? 'TOKEN=TOKEN';
        $parts[] = $constantFields;

        return implode(',', $parts);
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
                    'gateway_reference' => $request->gatewayReference ?? '',
                    'amount' => $this->signatureService->formatGatewayAmount((int) ($request->amount ?? 0), $this->definition->amount_divisor),
                    default => $request->rawData[$ourField] ?? '',
                };
            }

            $payload[$gwField] = $value;
        }

        // Add RSA signature to verify payload
        $message = $this->buildSignatureMessage($payload);
        $payload['signature'] = $this->signatureService->signRsaSha256(
            $message,
            $this->credentials['credential_pfx_path'],
            $this->credentials['credential_pfx_pass'],
        );

        return $payload;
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

    private function expandUrl(?string $template): ?string
    {
        if ($template === null) {
            return null;
        }

        return str_replace(
            ['{base_url}'],
            [$this->credentials['base_url'] ?? 'https://sit.connectips.com'],
            $template,
        );
    }
}
