<?php

declare(strict_types=1);

namespace Ibiz\Modules\PaymentGateway\Contracts;

use Ibiz\Modules\PaymentGateway\Data\CheckoutUrl;
use Ibiz\Modules\PaymentGateway\Data\MobileSession;
use Ibiz\Modules\PaymentGateway\Data\PaymentCallback;
use Ibiz\Modules\PaymentGateway\Data\PaymentRequest;
use Ibiz\Modules\PaymentGateway\Data\PaymentResult;
use Ibiz\Modules\PaymentGateway\Data\RefundResult;

interface PaymentGateway
{
    /** Create a hosted checkout session and return the redirect URL / form. */
    public function createCheckout(PaymentRequest $request): CheckoutUrl;

    /** Process and verify a callback from the gateway. */
    public function callback(PaymentCallback $request): PaymentCallback;

    /** Verify a payment's status using the gateway's lookup API. */
    public function verify(PaymentCallback $request): PaymentCallback;

    /** Refund a captured payment. */
    public function refund(PaymentResult $payment, float $amount): RefundResult;

    /** Create a mobile SDK session. */
    public function createMobileSession(PaymentRequest $request): MobileSession;
}
