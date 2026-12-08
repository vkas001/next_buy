<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Exceptions;

use RuntimeException;

/**
 * Raised when an outbound stock movement would drive `current_quantity`
 * negative and the company has not enabled `allow_negative_stock`.
 *
 * Controllers translate this to a 422 response (client error), never a 500.
 */
class InsufficientStockException extends RuntimeException
{
    public static function forItem(int $itemId, ?int $branchId, float $available, float $requested): self
    {
        $branch = $branchId !== null ? " at branch #{$branchId}" : '';

        return new self(sprintf(
            'Insufficient stock for item #%d%s: available %s, requested %s.',
            $itemId,
            $branch,
            self::format($available),
            self::format($requested),
        ));
    }

    private static function format(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.') ?: '0';
    }
}
