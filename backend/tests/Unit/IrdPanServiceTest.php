<?php

namespace Tests\Unit;

use App\Services\Ird\IrdPanService;
use Tests\TestCase;

/**
 * Parsing/validation coverage for IrdPanService. The Playwright sidecar is
 * stubbed at the runSidecar() seam so no browser is launched.
 */
class IrdPanServiceTest extends TestCase
{
    private function serviceReturning(string $output): IrdPanService
    {
        return new class($output) extends IrdPanService
        {
            public function __construct(private string $output) {}

            protected function runSidecar(string $pan): string
            {
                return $this->output;
            }
        };
    }

    public function test_rejects_a_malformed_pan_before_running_the_sidecar(): void
    {
        $result = $this->serviceReturning('')->search('abc');

        $this->assertFalse($result['success']);
        $this->assertSame('Invalid PAN format. Must be 9-10 digits.', $result['error']);
    }

    public function test_returns_data_when_ird_responds_with_code_one(): void
    {
        $output = json_encode([
            'httpStatus' => 200,
            'body' => ['message' => '', 'code' => 1, 'data' => ['panDetails' => [['pan' => '100000001']]]],
        ]);

        $result = $this->serviceReturning($output)->search('100000001');

        $this->assertTrue($result['success']);
        $this->assertSame('100000001', $result['data']['panDetails'][0]['pan']);
    }

    public function test_returns_not_found_when_ird_responds_with_code_zero(): void
    {
        $output = json_encode([
            'httpStatus' => 400,
            'body' => ['message' => 'Failed to fetch PAN data.', 'code' => 0],
        ]);

        $result = $this->serviceReturning($output)->search('100000001');

        $this->assertFalse($result['success']);
        $this->assertSame('Failed to fetch PAN data.', $result['error']);
    }

    public function test_surfaces_a_sidecar_error(): void
    {
        $output = json_encode(['error' => 'IRD lookup timed out before the search response was received.']);

        $result = $this->serviceReturning($output)->search('100000001');

        $this->assertFalse($result['success']);
        $this->assertSame('IRD lookup timed out before the search response was received.', $result['error']);
    }

    public function test_handles_unreadable_sidecar_output(): void
    {
        $result = $this->serviceReturning('not json')->search('100000001');

        $this->assertFalse($result['success']);
        $this->assertSame('IRD lookup returned an unexpected response.', $result['error']);
    }
}
