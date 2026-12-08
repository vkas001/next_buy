<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Channels;

use Ibiz\Modules\Notifications\Contracts\NotificationChannel;
use Ibiz\Modules\Notifications\Models\NtfNotification;
use Ibiz\Modules\Notifications\Services\SmsProviderRegistry;
use Ibiz\Modules\Notifications\Support\DeliveryResult;
use Ibiz\Modules\Notifications\Support\NotificationMessage;
use Ibiz\Modules\Notifications\Support\SmsMessage;

/**
 * SMS channel: delivers through the resolved SMS provider. The recipient is
 * taken from the sanitized payload (`data.phone`); a message without a number
 * is skipped, not failed.
 */
final class SmsChannel implements NotificationChannel
{
    public function __construct(private readonly SmsProviderRegistry $registry) {}

    public function key(): string
    {
        return 'sms';
    }

    public function deliver(NotificationMessage $message, NtfNotification $notification): DeliveryResult
    {
        $to = $message->data['phone'] ?? null;

        if (! is_string($to) || $to === '') {
            return DeliveryResult::skipped('No recipient phone number.');
        }

        $provider = $this->registry->resolve();
        $result = $provider->send(new SmsMessage(
            to: $to,
            body: $message->body ?? $message->title ?? $message->type,
            from: null,
        ));

        return $result->ok
            ? DeliveryResult::sent($result->provider)
            : DeliveryResult::failed($result->error ?? 'SMS delivery failed.', $result->provider);
    }
}
