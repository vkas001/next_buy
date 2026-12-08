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
 * Generic handler for HMAC form-POST gateways (eSewa Epay, etc.).
 *
 * Flow: Build form fields → HMAC sign → form POST → callback (Base64 or query) → status check.
 */
class HmacFormPostGateway implements PaymentGateway
{
    public function __construct(
        private readonly GatewayDefinition $definition,
        private readonly array $credentials,
        private readonly SignatureService $signatureService,
    ) {}

    public function createCheckout(PaymentRequest $request): CheckoutUrl
    {
        $fields = $this->buildFormFields($request);

        // Generate HMAC signature
        $signedFieldNames = $fields['signed_field_names'] ?? $this->getDefaultSignedFields();
        $signature = $this->signatureService->signHmacSha256(
            $this->extractSignedValues($fields, explode(',', $signedFieldNames)),
            $this->credentials['secret_key'],
            'comma_separated',
        );

        $fields['signature'] = $signature;

        return new CheckoutUrl(
            url: $this->expandUrl($this->definition->checkout_url_template),
            method: 'POST',
            gatewayReference: $request->idempotencyKey,
            fields: $fields,
        );
    }

    public function callback(PaymentCallback $request): PaymentCallback
    {
        // For Base64 callbacks (eSewa), decode the body
        $data = $request->rawData;

        if ($this->definition->callback_type === 'base64_body' && isset($data['data'])) {
            $decoded = base64_decode($data['data'], true);
            if ($decoded !== false) {
                $data = json_decode($decoded, true) ?? $data;
            }
        }

        // Verify HMAC
        $signedFields = $this->extractCallbackSignedFields($data);
        $expectedSignature = $data['signature'] ?? $data['s'] ?? '';

        $this->signatureService->verifyHmacSha256(
            $signedFields,
            $this->credentials['secret_key'],
            $expectedSignature,
            $this->definition->signature_input_format,
        );

        // Optionally call status check endpoint
        if ($this->definition->verify_url_template) {
            return $this->checkStatusAndMap($data, $request);
        }

        return $this->mapDataToCallback($data, $request->amount);
    }

    public function verify(PaymentCallback $request): PaymentCallback
    {
        $divisor = $this->definition->amount_divisor;
        $expected = $request->amount;

        $data = [
            'product_code' => $this->credentials['product_code'] ?? '',
            'total_amount' => $this->signatureService->formatGatewayAmount((int) ($request->amount ?? 0), $divisor),
            'transaction_uuid' => $request->gatewayReference ?? '',
        ];

        $response = Http::get($this->expandUrl($this->definition->verify_url_template), $data);

        $result = $response->json();

        $statusMapping = $this->definition->status_mapping ?? [];
        $rawStatus = $result['status'] ?? '';

        $rawAmount = $result['total_amount'] ?? null;
        $amount = $rawAmount === null
            ? null
            : $this->signatureService->parseGatewayAmount($rawAmount, $divisor);

        $this->assertAmountMatches($expected, $amount);

        return new PaymentCallback(
            gatewayReference: $result['transaction_uuid'] ?? $request->gatewayReference,
            gatewayTransactionId: $result['transaction_code'] ?? null,
            amount: $amount,
            status: $statusMapping[$rawStatus] ?? $rawStatus,
            rawStatus: $rawStatus,
            rawData: $result ?? [],
            verified: ($statusMapping[$rawStatus] ?? '') === 'completed',
        );
    }

    public function refund(PaymentResult $payment, float $amount): RefundResult
    {
        return new RefundResult(success: false, failureReason: 'Refunds not available via API for this gateway. Use portal.');
    }

    public function createMobileSession(PaymentRequest $request): MobileSession
    {
        return new MobileSession;
    }

    private function buildFormFields(PaymentRequest $request): array
    {
        $fields = $this->definition->checkout_fields ?? [];
        $form = [];
        $signed = [];

        foreach ($fields as $field) {
            $ourField = $field['our_field'] ?? '';
            $gwField = $field['gateway_field'] ?? '';

            if ($field['from_credential'] ?? false) {
                $value = $this->credentials[$field['from_credential']] ?? $field['default'] ?? '';
            } else {
                $value = match ($ourField) {
                    'amount' => $this->signatureService->formatGatewayAmount($request->amount, $this->definition->amount_divisor),
                    'total_amount' => $this->signatureService->formatGatewayAmount($request->amount, $this->definition->amount_divisor),
                    'tax_amount' => $field['default'] ?? '0',
                    'product_service_charge' => $field['default'] ?? '0',
                    'product_delivery_charge' => $field['default'] ?? '0',
                    'idempotency_key' => $request->idempotencyKey,
                    'product_code' => $this->credentials['product_code'] ?? '',
                    'success_url' => $request->returnUrl ?? $field['default'] ?? '',
                    'failure_url' => $request->failureUrl ?? $field['default'] ?? '',
                    'signed_field_names' => $field['default'] ?? 'total_amount,transaction_uuid,product_code',
                    'description' => $request->description ?? '',
                    'customer_name' => $request->customerName ?? '',
                    'customer_email' => $request->customerEmail ?? '',
                    'customer_phone' => $request->customerPhone ?? '',
                    default => $request->extra[$ourField] ?? $field['default'] ?? '',
                };
            }

            $form[$gwField] = (string) $value;

            if ($field['signed'] ?? false) {
                $signed[$gwField] = (string) $value;
            }
        }

        return $form;
    }

    private function extractSignedValues(array $fields, array $order): array
    {
        $result = [];
        foreach ($order as $key) {
            $key = trim($key);
            $result[$key] = $fields[$key] ?? '';
        }

        return $result;
    }

    private function getDefaultSignedFields(): string
    {
        return 'total_amount,transaction_uuid,product_code';
    }

    private function extractCallbackSignedFields(array $data): array
    {
        $fields = $this->definition->callback_fields ?? [];
        $signed = [];
        $order = [];

        foreach ($fields as $field) {
            if ($field['signed'] ?? false) {
                $gwField = $field['gateway_field'] ?? '';
                $signed[$gwField] = (string) ($data[$gwField] ?? '');
                $order[] = $gwField;
            }
        }

        // For eSewa, the signature covers comma-separated values in the order of signed fields
        ksort($signed);

        return $signed;
    }

    private function checkStatusAndMap(array $data, PaymentCallback $request): PaymentCallback
    {
        return $this->verify($request);
    }

    private function mapDataToCallback(array $data, ?int $expectedAmount = null): PaymentCallback
    {
        $statusMapping = $this->definition->status_mapping ?? [];
        $rawStatus = $data['status'] ?? '';

        $rawAmount = $data['total_amount'] ?? $data['amount'] ?? null;
        $amount = $rawAmount === null
            ? null
            : $this->signatureService->parseGatewayAmount($rawAmount, $this->definition->amount_divisor);

        $this->assertAmountMatches($expectedAmount, $amount);

        return new PaymentCallback(
            gatewayReference: $data['transaction_uuid'] ?? null,
            gatewayTransactionId: $data['transaction_code'] ?? null,
            amount: $amount,
            status: $statusMapping[$rawStatus] ?? $rawStatus,
            rawStatus: $rawStatus,
            rawData: $data,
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

    private function expandUrl(?string $template): ?string
    {
        if ($template === null) {
            return null;
        }

        return str_replace(
            ['{base_url}'],
            [$this->credentials['base_url'] ?? 'https://rc.esewa.com.np'],
            $template,
        );
    }
}
