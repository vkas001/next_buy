<?php

declare(strict_types=1);

namespace Tests\Unit;

use Ibiz\Modules\Masters\Support\CashDenominationBreakdown;
use PHPUnit\Framework\TestCase;

/**
 * Cash count uses the company's denominations (largest first) and reports the
 * total in words. Values are integer minor units (paisa) per the money policy.
 */
class CashDenominationBreakdownTest extends TestCase
{
    /**
     * @var list<array{name: string, value: int}>
     */
    private const DENOMINATIONS = [
        ['name' => 'One Thousand Rupees', 'value' => 100000],
        ['name' => 'Five Hundred Rupees', 'value' => 50000],
        ['name' => 'One Hundred Rupees', 'value' => 10000],
        ['name' => 'Fifty Paisa', 'value' => 50],
    ];

    public function test_breakdown_uses_largest_denominations_first(): void
    {
        $breakdown = CashDenominationBreakdown::build(150000, self::DENOMINATIONS);

        $this->assertSame(150000, $breakdown['total']);
        $this->assertSame('Rupees One Thousand Five Hundred Only', $breakdown['total_in_words']);

        $this->assertSame([
            ['value' => 100000, 'count' => 1],
            ['value' => 50000, 'count' => 1],
        ], array_map(fn (array $row): array => ['value' => $row['value'], 'count' => $row['count']], $breakdown['rows']));
    }

    public function test_breakdown_handles_subunit_remainder(): void
    {
        $breakdown = CashDenominationBreakdown::build(100075, self::DENOMINATIONS);

        $this->assertSame(100050, $breakdown['total']);
        $this->assertSame('Rupees One Thousand and Fifty Paisa Only', $breakdown['total_in_words']);
        $this->assertSame(50, $breakdown['rows'][1]['value']);
        $this->assertSame(1, $breakdown['rows'][1]['count']);
    }

    public function test_empty_denominations_yield_no_rows(): void
    {
        $breakdown = CashDenominationBreakdown::build(150000, []);

        $this->assertSame([], $breakdown['rows']);
        $this->assertSame(0, $breakdown['total']);
        $this->assertSame('Rupees Zero Only', $breakdown['total_in_words']);
    }

    /**
     * At factor 1000 the values are thousandths, so the amount is split and
     * rendered at scale 3 instead of the hardcoded paisa scale of 2.
     */
    public function test_breakdown_renders_scaled_units_for_non_hundred_factor(): void
    {
        $denominations = [
            ['name' => 'One Hundred Rupees', 'value' => 100000],
            ['name' => 'Fifty Rupees', 'value' => 50000],
            ['name' => 'Ten Rupees', 'value' => 10000],
            ['name' => 'Five Rupees', 'value' => 5000],
            ['name' => 'One Rupee', 'value' => 1000],
            ['name' => 'One Hundred Paisa', 'value' => 100],
            ['name' => 'Fifty Paisa', 'value' => 50],
            ['name' => 'Twenty-Five Paisa', 'value' => 25],
        ];

        $breakdown = CashDenominationBreakdown::build(168375, $denominations, 'Rupees', 'Paisa', 3);

        $this->assertSame(168375, $breakdown['total']);
        $this->assertSame('168.375', $breakdown['total_text']);
        $this->assertSame(
            'Rupees One Hundred and Sixty Eight and Three Hundred and Seventy Five Paisa Only',
            $breakdown['total_in_words'],
        );

        $this->assertSame([
            ['value' => 100000, 'count' => 1],
            ['value' => 50000, 'count' => 1],
            ['value' => 10000, 'count' => 1],
            ['value' => 5000, 'count' => 1],
            ['value' => 1000, 'count' => 3],
            ['value' => 100, 'count' => 3],
            ['value' => 50, 'count' => 1],
            ['value' => 25, 'count' => 1],
        ], array_map(fn (array $row): array => ['value' => $row['value'], 'count' => $row['count']], $breakdown['rows']));

        $this->assertSame('100.000', $breakdown['rows'][0]['value_text']);
        $this->assertSame('3.000', $breakdown['rows'][4]['subtotal_text']);
    }
}
