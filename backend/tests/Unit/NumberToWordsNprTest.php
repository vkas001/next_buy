<?php

declare(strict_types=1);

namespace Tests\Unit;

use Ibiz\Modules\Masters\Support\NumberToWordsNpr;
use PHPUnit\Framework\TestCase;

/**
 * Amount formatting is scale-aware (R58/R59): the minor/major split must use
 * 10 ** scale, never a hardcoded 100, while the lakh/crore grouping of the
 * major part stays identical at every scale.
 */
class NumberToWordsNprTest extends TestCase
{
    public function test_format_minor_respects_the_scale(): void
    {
        $this->assertSame('1,23,456', NumberToWordsNpr::formatMinor(123456, 0));
        $this->assertSame('1,234.56', NumberToWordsNpr::formatMinor(123456, 2));
        $this->assertSame('168.375', NumberToWordsNpr::formatMinor(168375, 3));
        $this->assertSame('1,00,000.000', NumberToWordsNpr::formatMinor(100000000, 3));
    }

    public function test_format_minor_defaults_preserve_scale_two_output(): void
    {
        $this->assertSame('1,23,456.78', NumberToWordsNpr::formatMinor(12345678));
        $this->assertSame('1,23,456.78', NumberToWordsNpr::formatMinor(12345678, 2));
        $this->assertSame('-168.375', NumberToWordsNpr::formatMinor(-168375, 3));
    }

    public function test_amount_splits_major_and_minor_at_the_given_scale(): void
    {
        $this->assertSame(
            'Rupees One Hundred and Sixty Eight and Three Hundred and Seventy Five Paisa Only',
            NumberToWordsNpr::amount(168375, 'Rupees', 'Paisa', 3),
        );

        $this->assertSame(
            'Rupees One Lakh Sixty Eight Thousand Only',
            NumberToWordsNpr::amount(168000, 'Rupees', 'Paisa', 0),
        );
    }

    public function test_amount_defaults_preserve_scale_two_output(): void
    {
        $this->assertSame('Rupees One Lakh Only', NumberToWordsNpr::amount(10000000));
        $this->assertSame('Rupees One Thousand Five Hundred Only', NumberToWordsNpr::amount(150000));
    }
}
