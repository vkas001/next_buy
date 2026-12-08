<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PaymentFailed
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly int $paymentIntentId,
        public readonly string $reason,
        public readonly ?string $gatewayReference = null,
    ) {}
}
