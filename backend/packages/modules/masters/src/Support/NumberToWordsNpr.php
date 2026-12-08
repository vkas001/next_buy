<?php

namespace Ibiz\Modules\Masters\Support;

/**
 * Number-to-words for Nepali Rupees amounts.
 *
 * NPR uses South-Asian digit grouping (thousand → lakh → crore), so 100000
 * must read "One Lakh" and 10000000 "One Crore" — never "One Hundred
 * Thousand". The class is intentionally dependency-free so the document
 * renderer can convert amounts without booting the application, and the
 * lakh/crore boundary behaviour is unit-testable in isolation.
 */
final class NumberToWordsNpr
{
    /**
     * @var array<int, string>
     */
    private const UNITS = [
        0 => 'Zero',
        1 => 'One',
        2 => 'Two',
        3 => 'Three',
        4 => 'Four',
        5 => 'Five',
        6 => 'Six',
        7 => 'Seven',
        8 => 'Eight',
        9 => 'Nine',
        10 => 'Ten',
        11 => 'Eleven',
        12 => 'Twelve',
        13 => 'Thirteen',
        14 => 'Fourteen',
        15 => 'Fifteen',
        16 => 'Sixteen',
        17 => 'Seventeen',
        18 => 'Eighteen',
        19 => 'Nineteen',
    ];

    /**
     * @var array<int, string>
     */
    private const TENS = [
        20 => 'Twenty',
        30 => 'Thirty',
        40 => 'Forty',
        50 => 'Fifty',
        60 => 'Sixty',
        70 => 'Seventy',
        80 => 'Eighty',
        90 => 'Ninety',
    ];

    /**
     * Convert a whole number to words using lakh/crore grouping.
     */
    public static function words(int|float $number): string
    {
        $number = (int) round($number);

        if ($number === 0) {
            return 'Zero';
        }

        $words = self::integerToWords(abs($number));

        return $number < 0 ? 'Minus '.$words : $words;
    }

    /**
     * Legal amount text for an integer scaled value (R58/R59). `$scale` is the
     * company's money scale (2 = paisa, 3 = factor 1000, …); the major/minor
     * split uses 10 ** $scale rather than a hardcoded 100.
     */
    public static function amount(
        int $minorUnits,
        string $currency = 'Rupees',
        string $subUnit = 'Paisa',
        int $scale = 2,
    ): string {
        $power = self::scaleFactor($scale);
        $absolute = abs($minorUnits);
        $major = intdiv($absolute, $power);
        $minor = $absolute % $power;

        $text = $currency.' '.self::integerToWords($major);

        if ($minor > 0) {
            $text .= ' and '.self::integerToWords($minor).' '.$subUnit;
        }

        $text .= ' Only';

        return $minorUnits < 0 ? 'Minus '.$text : $text;
    }

    /**
     * Format a scaled value with NPR lakh/crore digit grouping
     * (e.g. 12345678 at scale 2 → "1,23,456.78"; 168375 at scale 3 → "168.375").
     * The lakh/crore grouping of the major part is unchanged for every scale.
     */
    public static function formatMinor(int $minorUnits, int $scale = 2, string $decimalSeparator = '.'): string
    {
        $scale = max(0, $scale);
        $power = self::scaleFactor($scale);
        $absolute = abs($minorUnits);
        $major = intdiv($absolute, $power);
        $minor = $absolute % $power;

        $formatted = self::groupIndian((string) $major);

        if ($scale > 0) {
            $formatted .= $decimalSeparator.str_pad((string) $minor, $scale, '0', STR_PAD_LEFT);
        }

        return $minorUnits < 0 ? '-'.$formatted : $formatted;
    }

    /**
     * 10 ** scale (clamped at 0) — the minor-unit divisor for a money scale.
     */
    private static function scaleFactor(int $scale): int
    {
        return 10 ** max(0, $scale);
    }

    private static function integerToWords(int $number): string
    {
        if ($number === 0) {
            return 'Zero';
        }

        $parts = [];

        $crore = intdiv($number, 10000000);
        $number %= 10000000;

        $lakh = intdiv($number, 100000);
        $number %= 100000;

        $thousand = intdiv($number, 1000);
        $number %= 1000;

        $hundred = intdiv($number, 100);
        $remainder = $number % 100;

        if ($crore > 0) {
            $parts[] = self::belowThousand($crore).' Crore';
        }

        if ($lakh > 0) {
            $parts[] = self::belowThousand($lakh).' Lakh';
        }

        if ($thousand > 0) {
            $parts[] = self::belowThousand($thousand).' Thousand';
        }

        if ($hundred > 0) {
            $parts[] = self::belowHundred($hundred).' Hundred';
        }

        if ($remainder > 0) {
            $prefix = ($parts !== [] && $hundred > 0) ? 'and ' : '';
            $parts[] = $prefix.self::belowHundred($remainder);
        }

        return implode(' ', $parts);
    }

    private static function belowThousand(int $number): string
    {
        $hundred = intdiv($number, 100);
        $remainder = $number % 100;

        $parts = [];

        if ($hundred > 0) {
            $parts[] = self::belowHundred($hundred).' Hundred';
        }

        if ($remainder > 0) {
            $prefix = $parts !== [] ? 'and ' : '';
            $parts[] = $prefix.self::belowHundred($remainder);
        }

        return implode(' ', $parts);
    }

    private static function belowHundred(int $number): string
    {
        if ($number < 20) {
            return self::UNITS[$number];
        }

        $tens = intdiv($number, 10) * 10;
        $units = $number % 10;

        return self::TENS[$tens].($units > 0 ? ' '.self::UNITS[$units] : '');
    }

    private static function groupIndian(string $digits): string
    {
        if (strlen($digits) <= 3) {
            return $digits;
        }

        $lastThree = substr($digits, -3);
        $rest = substr($digits, 0, -3);
        $rest = (string) preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);

        return $rest.','.$lastThree;
    }
}
