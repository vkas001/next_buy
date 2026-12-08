<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PaymentCaptured
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly int $paymentIntentId,
        public readonly string $scope,       // company | tenant
        public readonly ?int $companyId = null,
        public readonly ?string $tenantId = null,
        public readonly ?int $payableId = null,
        public readonly ?string $payableType = null,
        public readonly ?string $gatewayReference = null,
        public readonly ?string $gatewayTransactionId = null,
    ) {}
}
