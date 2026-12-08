<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Data;

class PaymentCallback
{
    public function __construct(
        public readonly ?string $gatewayReference = null,
        public readonly ?string $gatewayIntentId = null,
        public readonly ?string $gatewayTransactionId = null,
        public readonly ?int $amount = null,       // paisa
        public readonly ?string $status = null,
        public readonly ?string $rawStatus = null,
        public readonly array $rawData = [],
        public readonly bool $verified = false,
        public readonly ?string $failureReason = null,
        public readonly ?string $customerPhone = null,
        public readonly ?string $productCode = null,
    ) {}
}
