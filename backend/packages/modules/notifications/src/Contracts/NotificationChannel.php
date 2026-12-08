<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Contracts;

use Ibiz\Modules\Notifications\Models\NtfNotification;
use Ibiz\Modules\Notifications\Support\DeliveryResult;
use Ibiz\Modules\Notifications\Support\NotificationMessage;

/**
 * A delivery channel is a provider seam: adding SMS/WhatsApp/push later is a
 * new implementation registered on the channel registry — the dispatcher and
 * the type catalog never change.
 */
interface NotificationChannel
{
    /** Stable channel key, e.g. `in_app`, `mail`, `log`, `push`. */
    public function key(): string;

    public function deliver(NotificationMessage $message, NtfNotification $notification): DeliveryResult;
}
