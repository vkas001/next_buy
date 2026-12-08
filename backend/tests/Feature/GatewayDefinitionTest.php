<?php

namespace Tests\Feature;

use Ibiz\Modules\PaymentGateway\Models\GatewayDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GatewayDefinitionTest extends TestCase
{
    use RefreshDatabase;

    public function test_khalti_config_seeded_and_valid(): void
    {
        $khalti = GatewayDefinition::query()->where('key', 'khalti')->firstOrFail();

        $this->assertSame('api_redirect', $khalti->protocol);
        $this->assertSame('paisa', $khalti->amount_format);
        $this->assertSame(1, $khalti->amount_divisor);
        $this->assertSame('hmac_sha256', $khalti->signature_algorithm);
        $this->assertSame('sorted_concat', $khalti->signature_input_format);
        $this->assertTrue($khalti->is_active);

        $this->assertIsArray($khalti->checkout_fields);
        $this->assertIsArray($khalti->callback_fields);
        $this->assertIsArray($khalti->status_mapping);
        $this->assertArrayHasKey('Completed', $khalti->status_mapping);
        $this->assertSame('completed', $khalti->status_mapping['Completed']);
    }

    public function test_esewa_config_seeded_and_valid(): void
    {
        $esewa = GatewayDefinition::query()->where('key', 'esewa')->firstOrFail();

        $this->assertSame('hmac_form_post', $esewa->protocol);
        $this->assertSame('decimal_rupees', $esewa->amount_format);
        $this->assertSame(100, $esewa->amount_divisor);
        $this->assertSame('base64_body', $esewa->callback_type);
        $this->assertTrue($esewa->is_active);

        $this->assertIsArray($esewa->checkout_fields);
        $signedFields = array_values(array_filter($esewa->checkout_fields, fn ($f) => ($f['signed'] ?? false)));
        $this->assertNotEmpty($signedFields);
    }

    public function test_connectips_config_seeded_and_valid(): void
    {
        $connectips = GatewayDefinition::query()->where('key', 'connectips')->firstOrFail();

        $this->assertSame('rsa_form_post', $connectips->protocol);
        $this->assertSame('pull_only', $connectips->callback_type);
        $this->assertSame('rsa_sha256withrsa', $connectips->signature_algorithm);
        $this->assertTrue($connectips->is_active);

        $this->assertIsArray($connectips->checkout_fields);
        $this->assertIsArray($connectips->extra_config);
        $this->assertArrayHasKey('credit_status_success', $connectips->extra_config);
    }

    public function test_new_gateway_insert_works_with_protocol(): void
    {
        GatewayDefinition::create([
            'key' => 'imepay',
            'display_name' => 'IME Pay',
            'protocol' => 'api_redirect',
            'checkout_url_template' => 'https://api.imepay.com.np/api/v1/payment/initiate/',
            'verify_url_template' => 'https://api.imepay.com.np/api/v1/payment/status/',
            'refund_url_template' => 'https://api.imepay.com.np/api/v1/payment/refund/',
            'auth_type' => 'header_key',
            'auth_header_template' => 'Key {secret_key}',
            'checkout_method' => 'api_redirect',
            'amount_format' => 'paisa',
            'amount_divisor' => 1,
            'callback_type' => 'redirect_query',
            'signature_algorithm' => 'hmac_sha256',
            'signature_input_format' => 'sorted_concat',
            'refund_type' => 'api',
            'cancel_type' => 'none',
            'checkout_fields' => [
                ['our_field' => 'amount', 'gateway_field' => 'amount', 'required' => true, 'signed' => true],
                ['our_field' => 'idempotency_key', 'gateway_field' => 'transaction_id', 'required' => true, 'signed' => true],
            ],
            'callback_fields' => [
                ['gateway_field' => 'transaction_id', 'our_field' => 'gateway_transaction_id', 'signed' => true],
                ['gateway_field' => 'status', 'our_field' => 'status', 'signed' => true],
            ],
            'status_mapping' => ['COMPLETED' => 'completed', 'PENDING' => 'pending', 'FAILED' => 'failed'],
            'group' => 'nepal',
            'sort_order' => 40,
            'is_active' => true,
        ]);

        $imepay = GatewayDefinition::query()->where('key', 'imepay')->firstOrFail();
        $this->assertSame('api_redirect', $imepay->protocol);
        $this->assertSame('completed', $imepay->status_mapping['COMPLETED']);
    }

    public function test_gateway_keys_are_unique(): void
    {
        $count = GatewayDefinition::query()->count();
        $unique = GatewayDefinition::query()->distinct()->count('key');

        $this->assertSame($count, $unique);
    }
}
