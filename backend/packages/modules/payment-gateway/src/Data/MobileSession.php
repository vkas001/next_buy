<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Data;

class MobileSession
{
    public function __construct(
        public readonly ?string $sessionId = null,
        public readonly ?string $paymentUrl = null,
        public readonly ?string $intentId = null,
        public readonly array $extra = [],
    ) {}
}
