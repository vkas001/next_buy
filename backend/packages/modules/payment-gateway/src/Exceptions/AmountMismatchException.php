<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Exceptions;

class AmountMismatchException extends PaymentException
{
    public function __construct(int $expected, int $received, ?\Throwable $previous = null)
    {
        parent::__construct(
            "Amount mismatch: expected {$expected}, received {$received}",
            422,
            $previous,
        );
    }
}
