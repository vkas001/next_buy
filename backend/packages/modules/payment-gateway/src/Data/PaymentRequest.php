<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Data;

class PaymentRequest
{
    public function __construct(
        public readonly string $idempotencyKey,
        public readonly int $amount,           // paisa
        public readonly string $currency = 'NPR',
        public readonly ?string $description = null,
        public readonly ?string $returnUrl = null,
        public readonly ?string $failureUrl = null,
        public readonly ?string $customerName = null,
        public readonly ?string $customerEmail = null,
        public readonly ?string $customerPhone = null,
        public readonly ?string $websiteUrl = null,
        public readonly array $extra = [],
    ) {}
}
