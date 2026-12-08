<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Gateways\Protocol;

use Ibiz\Modules\PaymentGateway\Contracts\PaymentGateway;
use Ibiz\Modules\PaymentGateway\Data\CheckoutUrl;
use Ibiz\Modules\PaymentGateway\Data\MobileSession;
use Ibiz\Modules\PaymentGateway\Data\PaymentCallback;
use Ibiz\Modules\PaymentGateway\Data\PaymentRequest;
use Ibiz\Modules\PaymentGateway\Data\PaymentResult;
use Ibiz\Modules\PaymentGateway\Data\RefundResult;

/**
 * Built-in manual / offline gateway (cash, bank transfer, cheque).
 *
 * No gateway interaction — direct capture. Always available.
 */
class ManualGateway implements PaymentGateway
{
    public function createCheckout(PaymentRequest $request): CheckoutUrl
    {
        return new CheckoutUrl(
            gatewayReference: $request->idempotencyKey,
        );
    }

    public function callback(PaymentCallback $request): PaymentCallback
    {
        // Callbacks not applicable to manual payments.
        return new PaymentCallback(
            gatewayReference: $request->gatewayReference,
            status: 'completed',
            verified: true,
        );
    }

    public function verify(PaymentCallback $request): PaymentCallback
    {
        return $this->callback($request);
    }

    public function refund(PaymentResult $payment, float $amount): RefundResult
    {
        return new RefundResult(
            success: true,
        );
    }

    public function createMobileSession(PaymentRequest $request): MobileSession
    {
        return new MobileSession;
    }
}
