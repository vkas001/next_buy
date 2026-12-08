<?php

declare(strict_types=1);

namespace Ibiz\Modules\Masters\Support;

use Ibiz\Modules\Masters\Models\CompanyCurrencySetting;
use InvalidArgumentException;

/**
 * Operational money precision for a company (R58/R59).
 *
 * Money is stored as a signed integer in the company's explicit
 * `calculation_factor` scaled units (paisa at factor 100, but the factor is
 * user-configurable — 1000, 10000, or any valid positive integer — and is NEVER
 * inferred from the currency code). Rates, percentages and quantities are NOT
 * money and stay decimal.
 *
 * All conversions here are exact integer arithmetic — no binary floats. Decimal
 * input is parsed as an exact decimal string and converted with integer
 * numerator/denominator math, rounded by the configured rounding method.
 */
final class MoneyPrecision
{
    public const ROUNDING_METHODS = ['half_up', 'half_down', 'up', 'down'];

    public function __construct(
        public readonly int $factor = 100,
        public readonly int $calculationScale = 2,
        public readonly int $displayScale = 2,
        public readonly int $postingScale = 2,
        public readonly string $roundingMethod = 'half_up',
    ) {
        if ($this->factor < 1) {
            throw new InvalidArgumentException('Money factor must be a positive integer.');
        }

        if (! in_array($this->roundingMethod, self::ROUNDING_METHODS, true)) {
            throw new InvalidArgumentException("Unsupported rounding method [{$this->roundingMethod}].");
        }
    }

    public static function defaults(): self
    {
        return new self;
    }

    /**
     * Build from the company's setting, falling back to the factor-100 defaults
     * so existing data keeps its exact meaning.
     */
    public static function fromSetting(?CompanyCurrencySetting $setting): self
    {
        if ($setting === null) {
            return self::defaults();
        }

        return new self(
            factor: max(1, (int) ($setting->calculation_factor ?? 100)),
            calculationScale: max(0, (int) ($setting->calculation_scale ?? 2)),
            displayScale: max(0, (int) ($setting->display_scale ?? 2)),
            postingScale: max(0, (int) ($setting->posting_scale ?? 2)),
            roundingMethod: in_array($setting->rounding_method, self::ROUNDING_METHODS, true)
                ? (string) $setting->rounding_method
                : 'half_up',
        );
    }

    /**
     * Exact decimal (or integer) major-unit input → signed scaled integer.
     * Accepts "168.375", "168,375" is NOT accepted (no separators), 168, 168.0.
     *
     * @throws InvalidArgumentException on non-numeric or over-precise input.
     */
    public function toScaledUnits(string|int|float $amount): int
    {
        if (is_float($amount)) {
            // A float has already lost precision; only accept it when it is an
            // exact integer to avoid silently importing binary-float error.
            if ((float) (int) $amount !== $amount) {
                throw new InvalidArgumentException(
                    'Float money input is not exact; pass a decimal string instead.'
                );
            }

            $amount = (string) (int) $amount;
        }

        $string = trim((string) $amount);

        if ($string === '' || preg_match('/^-?\d+(\.\d+)?$/', $string) !== 1) {
            throw new InvalidArgumentException("Invalid money amount [{$string}].");
        }

        $negative = str_starts_with($string, '-');
        $string = ltrim($string, '-');
        [$whole, $fraction] = array_pad(explode('.', $string, 2), 2, '');
        $scale = strlen($fraction);
        $numerator = ((int) $whole) * (10 ** $scale) + (int) ($fraction === '' ? '0' : $fraction);

        if ($negative) {
            $numerator *= -1;
        }

        return self::divide(
            $numerator * $this->factor,
            10 ** $scale,
            'half_up'
        );
    }

    /**
     * Exact quantity → integer scaled units at the given scale.
     *
     * Quantities are decimal (3dp by default), never money; they are parsed as
     * exact decimal strings and converted with integer math only.
     */
    public static function quantityToScaledUnits(string|int|float $quantity, int $scale = 3): int
    {
        $string = self::normalizeDecimal($quantity);
        $negative = str_starts_with($string, '-');
        $string = ltrim($string, '-');
        [$whole, $fraction] = array_pad(explode('.', $string, 2), 2, '');
        $actualScale = strlen($fraction);

        $numerator = ((int) $whole) * (10 ** $actualScale)
            + (int) ($fraction === '' ? '0' : $fraction);

        $scaled = $actualScale > $scale
            ? self::divide($numerator, 10 ** ($actualScale - $scale), 'half_up')
            : $numerator * (10 ** ($scale - $actualScale));

        return $negative ? -$scaled : $scaled;
    }

    /**
     * Exact money product of a scaled-unit price and a decimal quantity.
     *
     * The quantity stays decimal; the money result is an integer at the price's
     * scaled unit — never binary float.
     */
    public static function multiplyByQuantity(int $scaledUnitPrice, string|int|float $quantity, int $quantityScale = 3): int
    {
        return self::divide(
            self::quantityToScaledUnits($quantity, $quantityScale) * $scaledUnitPrice,
            10 ** $quantityScale,
            'half_up',
        );
    }

    /**
     * Exact quantity-weighted average unit cost.
     *
     * `(oldQty*oldCost + qtyIn*inCost) / (oldQty + qtyIn)`, rounded half-up to
     * the nearest scaled unit. Quantities are decimal; the money stays integer.
     * Falls back to the inbound cost when there is no quantity to average.
     */
    public static function weightedAverageCost(
        string|int|float $oldQuantity,
        int $oldUnitCost,
        string|int|float $quantityIn,
        int $inUnitCost,
        int $quantityScale = 3,
    ): int {
        $oldScaled = self::quantityToScaledUnits($oldQuantity, $quantityScale);
        $inScaled = self::quantityToScaledUnits($quantityIn, $quantityScale);
        $denominator = $oldScaled + $inScaled;

        if ($denominator <= 0) {
            return $inUnitCost;
        }

        $numerator = ($oldScaled * $oldUnitCost) + ($inScaled * $inUnitCost);

        return self::divide($numerator, $denominator, 'half_up');
    }

    /**
     * Parse a decimal quantity/money string exactly (no binary floats).
     */
    private static function normalizeDecimal(string|int|float $value): string
    {
        if (is_float($value)) {
            $value = rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');
        }

        $string = trim((string) $value);

        if ($string === '' || $string === '-' || preg_match('/^-?\d+(\.\d+)?$/', $string) !== 1) {
            throw new InvalidArgumentException("Invalid decimal value [{$string}].");
        }

        return $string;
    }

    /**
     * Round a scaled integer to the authoritative posting precision.
     */
    public function roundToPosting(int $scaled): int
    {
        return $this->roundToScale($scaled, $this->postingScale, $this->roundingMethod);
    }

    /**
     * Round a scaled integer to an arbitrary decimal scale, e.g. 2 places for
     * factor 1000 → 168.375 becomes 168.38 with half_up.
     */
    public function roundToScale(int $scaled, int $scale, ?string $method = null): int
    {
        $method ??= $this->roundingMethod;
        $power = 10 ** max(0, $scale);

        // scaled/factor × 10^scale → integer units at that scale, then back.
        $units = self::divide($scaled * $power, $this->factor, $method);

        return self::divide($units * $this->factor, $power, $method);
    }

    /**
     * Canonical decimal string at the given scale (defaults to the display
     * scale). Rendering only — never use this for further arithmetic.
     */
    public function toDecimal(int $scaled, ?int $scale = null, ?string $method = null): string
    {
        $scale ??= $this->displayScale;
        $method ??= $this->roundingMethod;
        $rounded = $this->roundToScale($scaled, $scale, $method);
        $scaleDivisor = 10 ** max(0, $scale);

        // (rounded/factor) as an exact decimal with $scale digits.
        $units = self::divide($rounded * $scaleDivisor, $this->factor, $method);

        return $this->formatUnits($units, $scale);
    }

    /**
     * @return array{factor: int, calculation_scale: int, display_scale: int, posting_scale: int, rounding_method: string}
     */
    public function snapshot(): array
    {
        return [
            'factor' => $this->factor,
            'calculation_scale' => $this->calculationScale,
            'display_scale' => $this->displayScale,
            'posting_scale' => $this->postingScale,
            'rounding_method' => $this->roundingMethod,
        ];
    }

    private function formatUnits(int $units, int $scale): string
    {
        if ($scale === 0) {
            return (string) $units;
        }

        $sign = $units < 0 ? '-' : '';
        $digits = str_pad((string) abs($units), $scale + 1, '0', STR_PAD_LEFT);

        return $sign.substr($digits, 0, -$scale).'.'.substr($digits, -$scale);
    }

    /**
     * Integer division with an explicit rounding method (magnitude-aware,
     * sign-preserving) — the single rounding seam for money.
     */
    private static function divide(int $numerator, int $denominator, string $method): int
    {
        if ($denominator === 0) {
            throw new InvalidArgumentException('Cannot divide money by zero.');
        }

        $negative = ($numerator < 0) !== ($denominator < 0);
        $numerator = abs($numerator);
        $denominator = abs($denominator);

        $quotient = intdiv($numerator, $denominator);
        $remainder = $numerator % $denominator;

        if ($remainder !== 0) {
            $twice = $remainder * 2;
            $roundAway = match ($method) {
                'up' => true,
                'down' => false,
                'half_down' => $twice > $denominator,
                default => $twice >= $denominator, // half_up
            };

            if ($roundAway) {
                $quotient++;
            }
        }

        return $negative ? -$quotient : $quotient;
    }
}
