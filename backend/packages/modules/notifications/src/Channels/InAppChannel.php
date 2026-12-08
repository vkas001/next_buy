<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Channels;

use Ibiz\Modules\Notifications\Contracts\NotificationChannel;
use Ibiz\Modules\Notifications\Models\NtfNotification;
use Ibiz\Modules\Notifications\Support\DeliveryResult;
use Ibiz\Modules\Notifications\Support\NotificationMessage;

/**
 * In-app feed: the notification row itself is the delivery, so this channel is
 * always "sent" once the row exists.
 */
final class InAppChannel implements NotificationChannel
{
    public function key(): string
    {
        return 'in_app';
    }

    public function deliver(NotificationMessage $message, NtfNotification $notification): DeliveryResult
    {
        return DeliveryResult::sent('in_app');
    }
}
