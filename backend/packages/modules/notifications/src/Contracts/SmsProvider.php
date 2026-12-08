<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Contracts;

use Ibiz\Modules\Notifications\Support\SmsMessage;
use Ibiz\Modules\Notifications\Support\SmsResult;

/**
 * An SMS transport provider (Sparrow, Twilio, …). Adding a provider is a new
 * implementation + a registry factory — the SmsChannel and dispatcher never
 * change. Mirrors the payment-gateway provider pattern.
 */
interface SmsProvider
{
    /** Stable provider key, e.g. `log`, `sparrow`, `twilio`. */
    public function key(): string;

    public function send(SmsMessage $message): SmsResult;
}
