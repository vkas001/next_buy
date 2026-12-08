<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Contracts;

use Ibiz\Modules\Notifications\Support\PushMessage;
use Ibiz\Modules\Notifications\Support\PushResult;

/**
 * A push transport provider (FCM, APNs, …). Adding a provider is a new
 * implementation + a registry factory — the PushChannel and dispatcher never
 * change. Mirrors the SMS provider pattern.
 */
interface PushProvider
{
    /** Stable provider key, e.g. `log`, `fcm`, `apns`. */
    public function key(): string;

    public function send(PushMessage $message): PushResult;
}
