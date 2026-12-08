<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Exceptions;

/**
 * Raised when an outbound movement targets a blocked or expired stock batch.
 *
 * Extends InsufficientStockException so controllers already mapping that to a
 * 422 response handle it without a new catch branch.
 */
class BatchNotSellableException extends InsufficientStockException
{
    public static function blocked(string $batchNumber): self
    {
        return new self("Batch {$batchNumber} is blocked and cannot be issued.");
    }

    public static function expired(string $batchNumber): self
    {
        return new self("Batch {$batchNumber} is expired and cannot be issued.");
    }
}
