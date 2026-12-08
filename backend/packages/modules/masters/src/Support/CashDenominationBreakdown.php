<?php

declare(strict_types=1);

namespace Ibiz\Modules\Masters\Support;

/**
 * Cash-denomination breakdown (v1 residual decision C19).
 *
 * Given an integer minor-unit amount and the active cash denominations for a
 * currency, it produces the largest-first cash count (how many of each note and
 * coin make up the amount) and the amount in words for that total. Values are
 * minor units per the money policy (R58), so no float scaling is involved.
 */
final class CashDenominationBreakdown
{
    /**
     * @param  iterable<int, mixed>  $denominations  rows/models with `value` (scaled units, R58) and `name`
     * @param  int  $scale  the company's money scale (2 = factor 100, 3 = factor 1000, …)
     * @return array{
     *     rows: list<array{value: int, name: string, count: int, subtotal: int, value_text: string, subtotal_text: string}>,
     *     total: int,
     *     total_text: string,
     *     total_in_words: string
     * }
     */
    public static function build(
        int $amountMinor,
        iterable $denominations,
        string $currency = 'Rupees',
        string $subUnit = 'Paisa',
        int $scale = 2,
    ): array {
        $items = [];

        foreach ($denominations as $denomination) {
            $value = (int) (is_array($denomination) ? ($denomination['value'] ?? 0) : $denomination->value);
            if ($value <= 0) {
                continue;
            }

            $items[] = [
                'value' => $value,
                'name' => (string) (is_array($denomination) ? ($denomination['name'] ?? '') : $denomination->name),
            ];
        }

        usort($items, fn (array $a, array $b): int => $b['value'] <=> $a['value']);

        $remaining = abs($amountMinor);
        $total = 0;
        $rows = [];

        foreach ($items as $item) {
            $count = intdiv($remaining, $item['value']);
            if ($count <= 0) {
                continue;
            }

            $subtotal = $item['value'] * $count;
            $remaining -= $subtotal;
            $total += $subtotal;

            $rows[] = [
                'value' => $item['value'],
                'name' => $item['name'],
                'count' => $count,
                'subtotal' => $subtotal,
                'value_text' => NumberToWordsNpr::formatMinor($item['value'], $scale),
                'subtotal_text' => NumberToWordsNpr::formatMinor($subtotal, $scale),
            ];
        }

        return [
            'rows' => $rows,
            'total' => $total,
            'total_text' => NumberToWordsNpr::formatMinor($total, $scale),
            'total_in_words' => NumberToWordsNpr::amount($total, $currency, $subUnit, $scale),
        ];
    }
}
