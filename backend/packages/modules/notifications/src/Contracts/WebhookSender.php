<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Contracts;

use Ibiz\Modules\Notifications\Support\WebhookMessage;
use Ibiz\Modules\Notifications\Support\WebhookResult;

/**
 * A webhook transport (HTTP POST with an HMAC signature). Mirrors the SMS
 * provider pattern: a new implementation + registry factory, no channel change.
 */
interface WebhookSender
{
    /** Stable sender key, e.g. `http`. */
    public function key(): string;

    public function send(WebhookMessage $message): WebhookResult;
}
