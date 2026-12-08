<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Data;

class RefundResult
{
    public function __construct(
        public readonly bool $success = false,
        public readonly ?string $gatewayRefundId = null,
        public readonly ?string $failureReason = null,
        public readonly array $rawData = [],
    ) {}
}
