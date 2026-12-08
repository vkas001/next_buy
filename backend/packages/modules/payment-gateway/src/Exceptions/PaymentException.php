<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Exceptions;

class PaymentException extends \RuntimeException
{
    public function __construct(string $message = 'Payment processing error', int $code = 422, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
