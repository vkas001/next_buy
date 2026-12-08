<?php

namespace Tests\Feature;

use Ibiz\Modules\PaymentGateway\Data\PaymentCallback;
use Ibiz\Modules\PaymentGateway\Exceptions\AmountMismatchException;
use Ibiz\Modules\PaymentGateway\Gateways\Protocol\ApiRedirectGateway;
use Ibiz\Modules\PaymentGateway\Gateways\Protocol\HmacFormPostGateway;
use Ibiz\Modules\PaymentGateway\Models\GatewayDefinition;
use Ibiz\Modules\PaymentGateway\Services\SignatureService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Protocol handlers must apply `amount_divisor` to amounts in both directions
 * (decimal gateway amount ⇄ scaled minor units) and reject a callback whose
 * amount does not match the intent (R56).
 */
class PaymentGatewayProtocolAmountTest extends TestCase
{
    private function esewaDefinition(): GatewayDefinition
    {
        return new GatewayDefinition([
            'key' => 'esewa',
            'display_name' => 'eSewa',
            'protocol' => 'hmac_form_post',
            'verify_url_template' => 'https://gw.test/api/epay/transaction/status/',
            'amount_format' => 'decimal_rupees',
            'amount_divisor' => 100,
            'callback_type' => 'base64_body',
            'signature_algorithm' => 'hmac_sha256',
            'signature_input_format' => 'comma_separated',
            'callback_fields' => [],
            'checkout_fields' => [],
            'status_mapping' => ['COMPLETE' => 'completed', 'NOT_FOUND' => 'failed'],
        ]);
    }

    private function khaltiDefinition(int $divisor = 1): GatewayDefinition
    {
        return new GatewayDefinition([
            'key' => 'khalti',
            'display_name' => 'Khalti',
            'protocol' => 'api_redirect',
            'verify_url_template' => 'https://gw.test/api/v2/epayment/lookup/',
            'amount_format' => $divisor === 1 ? 'paisa' : 'decimal_rupees',
            'amount_divisor' => $divisor,
            'callback_type' => 'redirect_query',
            'signature_algorithm' => 'none',
            'signature_input_format' => 'sorted_concat',
            'verify_fields' => [],
            'checkout_fields' => [],
            'status_mapping' => ['Completed' => 'completed', 'Pending' => 'pending'],
        ]);
    }

    private function esewaGateway(): HmacFormPostGateway
    {
        return new HmacFormPostGateway($this->esewaDefinition(), [
            'secret_key' => 'secret',
            'product_code' => 'EPAYTEST',
            'base_url' => 'https://gw.test',
        ], new SignatureService);
    }

    public function test_hmac_verify_converts_decimal_amount_to_scaled_units(): void
    {
        Http::fake([
            'https://gw.test/*' => Http::response([
                'status' => 'COMPLETE',
                'total_amount' => '150.00',
                'transaction_uuid' => 'ref-1',
                'transaction_code' => 'code-1',
            ]),
        ]);

        $result = $this->esewaGateway()->verify(
            new PaymentCallback(gatewayReference: 'ref-1', amount: 15000),
        );

        $this->assertSame(15000, $result->amount);
        $this->assertSame('completed', $result->status);
        $this->assertTrue($result->verified);

        // The outgoing status check must speak decimal rupees (divisor 100).
        Http::assertSent(fn ($request) => str_contains($request->url(), '/status')
            && $request['total_amount'] === '150.00');
    }

    public function test_hmac_verify_rejects_amount_mismatch(): void
    {
        Http::fake([
            'https://gw.test/*' => Http::response([
                'status' => 'COMPLETE',
                'total_amount' => '150.00',
                'transaction_uuid' => 'ref-1',
            ]),
        ]);

        $this->expectException(AmountMismatchException::class);

        $this->esewaGateway()->verify(
            new PaymentCallback(gatewayReference: 'ref-1', amount: 10000),
        );
    }

    public function test_api_redirect_lookup_converts_decimal_amount_with_divisor(): void
    {
        Http::fake([
            'https://gw.test/*' => Http::response([
                'status' => 'Completed',
                'total_amount' => '150.00',
                'transaction_id' => 'txn-1',
                'pidx' => 'pidx-1',
            ]),
        ]);

        $gateway = new ApiRedirectGateway($this->khaltiDefinition(100), [
            'base_url' => 'https://gw.test',
        ], new SignatureService);

        $result = $gateway->verify(
            new PaymentCallback(gatewayReference: 'ref-1', amount: 15000),
        );

        $this->assertSame(15000, $result->amount);
        $this->assertSame('completed', $result->status);
    }

    public function test_api_redirect_lookup_rejects_amount_mismatch(): void
    {
        Http::fake([
            'https://gw.test/*' => Http::response([
                'status' => 'Completed',
                'total_amount' => '150.00',
                'transaction_id' => 'txn-1',
                'pidx' => 'pidx-1',
            ]),
        ]);

        $gateway = new ApiRedirectGateway($this->khaltiDefinition(100), [
            'base_url' => 'https://gw.test',
        ], new SignatureService);

        $this->expectException(AmountMismatchException::class);

        $gateway->verify(
            new PaymentCallback(gatewayReference: 'ref-1', amount: 10000),
        );
    }
}
