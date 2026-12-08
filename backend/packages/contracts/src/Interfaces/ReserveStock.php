<?php

declare(strict_types=1);

namespace Ibiz\Contracts\Interfaces;

/**
 * Composition seam: reserve or issue stock for an item.
 *
 * Implemented by the inventory module and consumed by verticals (e.g. pharmacy
 * dispensing) so stock moves flow through the single stock ledger.
 *
 * Quantities are decimal strings (scale 3) — never floats (money/quantity rule).
 */
interface ReserveStock
{
    /**
     * @param  string  $companyId  Active company id
     * @param  int|string  $itemId  Item id in the company DB
     * @param  string  $quantity  Decimal string, scale 3 (e.g. '1.500')
     * @param  string  $direction  'reserve' | 'issue'
     * @param  array<string, mixed>  $context  branch_id, reference_type, reference_id, …
     * @return array<string, mixed> resulting reservation/movement reference
     */
    public function reserve(
        string $companyId,
        int|string $itemId,
        string $quantity,
        string $direction = 'reserve',
        array $context = [],
    ): array;
}
