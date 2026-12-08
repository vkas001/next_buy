<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Accounting\VoucherPostingService;
use Ibiz\Modules\Accounting\Services\LedgerPoster;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * LedgerPoster validates balance/shape before touching the database, so the
 * rejection paths are pure unit tests.
 */
class LedgerPosterTest extends TestCase
{
    private function poster(): LedgerPoster
    {
        return new LedgerPoster(new VoucherPostingService);
    }

    public function test_rejects_an_empty_posting(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->poster()->post('school_fee_receipt', 1, '1', []);
    }

    public function test_rejects_an_unbalanced_posting(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unbalanced posting');

        $this->poster()->post('school_fee_receipt', 1, '1', [
            ['account' => 1, 'type' => 'D', 'amount' => 1000],
            ['account' => 2, 'type' => 'C', 'amount' => 900],
        ]);
    }

    public function test_rejects_an_invalid_line_type(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->poster()->post('school_fee_receipt', 1, '1', [
            ['account' => 1, 'type' => 'X', 'amount' => 1000],
        ]);
    }

    public function test_rejects_a_non_positive_amount(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->poster()->post('school_fee_receipt', 1, '1', [
            ['account' => 1, 'type' => 'D', 'amount' => 0],
        ]);
    }

    public function test_rejects_a_line_without_an_account(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->poster()->post('school_fee_receipt', 1, '1', [
            ['type' => 'D', 'amount' => 1000],
            ['type' => 'C', 'amount' => 1000],
        ]);
    }
}
