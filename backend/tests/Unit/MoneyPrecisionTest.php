<?php

declare(strict_types=1);

namespace Tests\Unit;

use Ibiz\Modules\Masters\Support\MoneyPrecision;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * R58/R59 money precision: money is a signed integer in the company's explicit
 * `calculation_factor` scaled units; the factor is configurable (100, 1000,
 * 10000, arbitrary), never inferred from a currency code, and all conversions
 * are exact integer math on decimal input (no binary floats).
 */
class MoneyPrecisionTest extends TestCase
{
    public function test_factor_100_round_trips(): void
    {
        $precision = new MoneyPrecision(factor: 100, calculationScale: 2);

        $this->assertSame(16838, $precision->toScaledUnits('168.38'));
        $this->assertSame('168.38', $precision->toDecimal(16838));
    }

    public function test_factor_1000_conversion(): void
    {
        $precision = new MoneyPrecision(factor: 1000, calculationScale: 3, displayScale: 3);

        $this->assertSame(168375, $precision->toScaledUnits('168.375'));
        $this->assertSame('168.375', $precision->toDecimal(168375));
    }

    public function test_factor_10000_conversion(): void
    {
        $precision = new MoneyPrecision(factor: 10000, calculationScale: 4, displayScale: 4);

        $this->assertSame(12345, $precision->toScaledUnits('1.2345'));
        $this->assertSame('1.2345', $precision->toDecimal(12345));
    }

    public function test_arbitrary_positive_factor(): void
    {
        // A non-decimal-power factor is valid: the factor is explicit, not inferred.
        $precision = new MoneyPrecision(factor: 3, calculationScale: 2, displayScale: 2);

        $this->assertSame(3, $precision->toScaledUnits('1'));
        $this->assertSame('1.00', $precision->toDecimal(3));
    }

    public function test_negative_amounts_are_signed_scaled_integers(): void
    {
        $precision = new MoneyPrecision(factor: 1000, calculationScale: 3, displayScale: 3);

        $this->assertSame(-168375, $precision->toScaledUnits('-168.375'));
        $this->assertSame('-168.375', $precision->toDecimal(-168375));
    }

    /**
     * Calculation precision differs from posting precision: a factor-1000 company
     * may calculate at 3 places and settle at 2.
     */
    public function test_calculation_precision_can_differ_from_posting_precision(): void
    {
        $precision = new MoneyPrecision(
            factor: 1000,
            calculationScale: 3,
            displayScale: 3,
            postingScale: 2,
            roundingMethod: 'half_up',
        );

        $calculated = $precision->toScaledUnits('168.375');
        $this->assertSame(168375, $calculated);

        $posted = $precision->roundToPosting($calculated);
        $this->assertSame(168380, $posted);
        $this->assertSame('168.38', $precision->toDecimal($posted, 2));
    }

    public function test_all_supported_rounding_methods(): void
    {
        $atHalf = 168375; // 168.375 at factor 1000

        $cases = [
            'half_up' => 168380,
            'half_down' => 168370,
            'up' => 168380,
            'down' => 168370,
        ];

        foreach ($cases as $method => $expected) {
            $precision = new MoneyPrecision(factor: 1000, postingScale: 2, roundingMethod: $method);
            $this->assertSame($expected, $precision->roundToPosting($atHalf), "rounding [{$method}]");
        }

        // Off-half values distinguish up/down from the half methods.
        $offHalf = 168374; // 168.374

        $this->assertSame(168370, (new MoneyPrecision(factor: 1000, postingScale: 2, roundingMethod: 'half_up'))->roundToPosting($offHalf));
        $this->assertSame(168380, (new MoneyPrecision(factor: 1000, postingScale: 2, roundingMethod: 'up'))->roundToPosting($offHalf));
        $this->assertSame(168370, (new MoneyPrecision(factor: 1000, postingScale: 2, roundingMethod: 'down'))->roundToPosting($offHalf));
    }

    public function test_negative_rounding_is_magnitude_aware(): void
    {
        $precision = new MoneyPrecision(factor: 1000, postingScale: 2, roundingMethod: 'up');

        // `up` rounds away from zero in either direction.
        $this->assertSame(-168380, $precision->roundToPosting(-168374));
    }

    /**
     * Decimal input must not introduce binary floating-point drift.
     */
    public function test_decimal_input_has_no_float_drift(): void
    {
        $precision = new MoneyPrecision(factor: 100);

        $sum = $precision->toScaledUnits('0.1') + $precision->toScaledUnits('0.2');

        $this->assertSame(30, $sum);
        $this->assertSame('0.30', $precision->toDecimal($sum));
    }

    public function test_factor_must_be_a_positive_integer(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new MoneyPrecision(factor: 0);
    }

    public function test_unknown_rounding_method_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new MoneyPrecision(roundingMethod: 'bankers');
    }

    public function test_non_numeric_and_non_exact_float_input_is_rejected(): void
    {
        $precision = new MoneyPrecision;

        $this->expectException(InvalidArgumentException::class);
        $precision->toScaledUnits('1,234.00');
    }

    public function test_snapshot_exposes_the_precision_profile(): void
    {
        $precision = new MoneyPrecision(
            factor: 1000,
            calculationScale: 3,
            displayScale: 2,
            postingScale: 2,
            roundingMethod: 'half_down',
        );

        $this->assertSame([
            'factor' => 1000,
            'calculation_scale' => 3,
            'display_scale' => 2,
            'posting_scale' => 2,
            'rounding_method' => 'half_down',
        ], $precision->snapshot());
    }

    public function test_defaults_preserve_legacy_factor_100_behaviour(): void
    {
        $precision = MoneyPrecision::defaults();

        $this->assertSame(100, $precision->factor);
        $this->assertSame('1234.56', $precision->toDecimal(123456));
    }

    public function test_multiply_by_quantity_is_integer_exact(): void
    {
        // 1.234 × 105.00 = 129.57 exactly (10500 × 1234 / 1000).
        $this->assertSame(12957, MoneyPrecision::multiplyByQuantity(10500, '1.234'));

        // Half-up rounding on the last minor unit: 0.005 × 10.00 = 0.05.
        $this->assertSame(5, MoneyPrecision::multiplyByQuantity(1000, '0.005'));

        // JSON numbers are quantities, not money; they must not drift.
        $this->assertSame(300, MoneyPrecision::multiplyByQuantity(1000, 0.3));
    }

    public function test_weighted_average_cost_is_exact_for_high_precision_cost(): void
    {
        // 2^53 + 1 is not representable as a float — integer math must keep it exact.
        $cost = 9007199254740993;

        $this->assertSame($cost, MoneyPrecision::weightedAverageCost(1, $cost, '0.001', $cost));
    }

    public function test_weighted_average_cost_rounds_half_up(): void
    {
        // (2×100 + 1×50) / 3 = 83.33 → 83
        $this->assertSame(83, MoneyPrecision::weightedAverageCost(2, 100, 1, 50));

        // (1×100 + 1×101) / 2 = 100.5 → 101
        $this->assertSame(101, MoneyPrecision::weightedAverageCost(1, 100, 1, 101));

        // No quantity to average → fall back to the inbound unit cost.
        $this->assertSame(777, MoneyPrecision::weightedAverageCost(0, 500, 0, 777));
    }
}
