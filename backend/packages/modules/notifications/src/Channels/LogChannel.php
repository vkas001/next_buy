<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Channels;

use Ibiz\Modules\Notifications\Contracts\NotificationChannel;
use Ibiz\Modules\Notifications\Models\NtfNotification;
use Ibiz\Modules\Notifications\Support\DeliveryResult;
use Ibiz\Modules\Notifications\Support\NotificationMessage;
use Illuminate\Support\Facades\Log;

/**
 * Placeholder transport for channels without a wired provider yet (SMS, push,
 * WhatsApp). Records the attempt in the log so the framework is exercised
 * end-to-end; a real provider replaces this without touching the dispatcher.
 */
final class LogChannel implements NotificationChannel
{
    public function __construct(private readonly string $channelKey) {}

    public function key(): string
    {
        return $this->channelKey;
    }

    public function deliver(NotificationMessage $message, NtfNotification $notification): DeliveryResult
    {
        Log::info('Notification queued on placeholder channel', [
            'channel' => $this->channelKey,
            'type' => $message->type,
            'notification_id' => $notification->id,
        ]);

        return DeliveryResult::sent('log');
    }
}
