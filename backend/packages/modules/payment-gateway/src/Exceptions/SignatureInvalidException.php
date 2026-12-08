<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Exceptions;

class SignatureInvalidException extends PaymentException
{
    public function __construct(string $message = 'Signature verification failed', ?\Throwable $previous = null)
    {
        parent::__construct($message, 422, $previous);
    }
}
