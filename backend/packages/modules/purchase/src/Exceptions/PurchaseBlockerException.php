<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A client-safe domain blocker (HTTP 422).
 *
 * Posting flows surface a blocker code (e.g.
 * `bill_quantity_exceeds_grn_accepted_quantity`) that maps 1:1 to the design's
 * blocker family so the frontend can render the exact reason without ever
 * seeing a raw exception or SQL internals.
 */
class PurchaseBlockerException extends HttpException
{
    public function __construct(
        public readonly string $blocker,
        string $message,
    ) {
        // Prefix the message so the blocker family is visible on the 422 body
        // (Laravel's default HttpException render only exposes the message).
        parent::__construct(422, $blocker.': '.$message);
    }

    public function getBlocker(): string
    {
        return $this->blocker;
    }
}
