<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Data;

class CheckoutUrl
{
    public function __construct(
        public readonly ?string $url = null,
        public readonly string $method = 'GET',
        public readonly ?string $gatewayReference = null,
        public readonly ?string $gatewayIntentId = null,
        public readonly array $fields = [],
        public readonly ?string $mobileSessionId = null,
    ) {}
}
