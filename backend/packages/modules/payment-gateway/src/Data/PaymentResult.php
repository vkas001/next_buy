<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Data;

class PaymentResult
{
    public function __construct(
        public readonly string $gatewayReference,
        public readonly ?string $gatewayTransactionId = null,
        public readonly int $amount = 0,
        public readonly string $status = 'initiated',
        public readonly array $rawData = [],
    ) {}
}
