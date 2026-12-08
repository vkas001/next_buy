<?php

namespace Tests\Unit;

use Ibiz\Modules\PaymentGateway\Exceptions\SignatureInvalidException;
use Ibiz\Modules\PaymentGateway\Services\SignatureService;
use PHPUnit\Framework\TestCase;

class SignatureServiceTest extends TestCase
{
    private SignatureService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new SignatureService;
    }

    public function test_hmac_sha256_sorted_concat_matches_expected(): void
    {
        $fields = ['amount' => '1000', 'transaction_uuid' => 'abc-123'];

        $signature = $this->service->signHmacSha256($fields, 'secret', 'sorted_concat');

        // expected: base64(hmac_sha256("amount=1000&transaction_uuid=abc-123", secret))
        $expected = base64_encode(hash_hmac('sha256', 'amount=1000&transaction_uuid=abc-123', 'secret', true));

        $this->assertSame($expected, $signature);
    }

    public function test_hmac_sha256_sorted_concat_is_key_sorted(): void
    {
        $fieldsA = ['zebra' => '1', 'alpha' => '2'];
        $fieldsB = ['alpha' => '2', 'zebra' => '1'];

        $this->assertSame(
            $this->service->signHmacSha256($fieldsA, 's'),
            $this->service->signHmacSha256($fieldsB, 's'),
        );
    }

    public function test_verify_hmac_sha256_passes_for_valid_signature(): void
    {
        $fields = ['total_amount' => '10.00', 'transaction_uuid' => 'uuid-1', 'product_code' => 'EPAYTEST'];
        $signature = $this->service->signHmacSha256($fields, 'secret', 'comma_separated');

        $this->service->verifyHmacSha256($fields, 'secret', $signature, 'comma_separated');

        $this->assertTrue(true); // no exception thrown
    }

    public function test_verify_hmac_sha256_throws_for_bad_signature(): void
    {
        $fields = ['total_amount' => '10.00', 'transaction_uuid' => 'uuid-1', 'product_code' => 'EPAYTEST'];

        $this->expectException(SignatureInvalidException::class);
        $this->service->verifyHmacSha256($fields, 'secret', 'tampered', 'comma_separated');
    }

    public function test_rupees_to_paisa_and_back(): void
    {
        $this->assertSame(1000, $this->service->rupeesToPaisa('10.00'));
        $this->assertSame('10.00', $this->service->paisaToRupees(1000));
        $this->assertSame('12.34', $this->service->paisaToRupees(1234));
    }

    public function test_comma_separated_respects_field_order(): void
    {
        $fields = ['b' => '2', 'a' => '1'];

        $this->assertSame('1,2', $this->service->buildCommaSeparated($fields, ['a', 'b']));
        $this->assertSame('2,1', $this->service->buildCommaSeparated($fields, ['b', 'a']));
    }
}
