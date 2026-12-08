<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ModulePurchased
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly string $tenantId,
        public readonly int $appModuleId,
        public readonly int $purchaseId,
        public readonly string $billingCycle,
        public readonly ?int $price = null,
    ) {}
}
