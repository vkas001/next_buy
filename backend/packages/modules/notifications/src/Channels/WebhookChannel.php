<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Channels;

use Ibiz\Modules\Notifications\Contracts\NotificationChannel;
use Ibiz\Modules\Notifications\Models\NtfNotification;
use Ibiz\Modules\Notifications\Support\DeliveryResult;
use Ibiz\Modules\Notifications\Support\NotificationMessage;
use Ibiz\Modules\Notifications\Support\WebhookMessage;
use Ibiz\Modules\Notifications\Webhook\WebhookSenderRegistry;

/**
 * Webhook channel: POSTs a signed payload to the company's configured endpoint.
 * No endpoint configured is a skip, not a failure.
 */
final class WebhookChannel implements NotificationChannel
{
    public function __construct(private readonly WebhookSenderRegistry $registry) {}

    public function key(): string
    {
        return 'webhook';
    }

    public function deliver(NotificationMessage $message, NtfNotification $notification): DeliveryResult
    {
        $sender = $this->registry->resolve();

        if ($sender === null) {
            return DeliveryResult::skipped('No webhook endpoint configured.');
        }

        $result = $sender->send(new WebhookMessage(
            event: $message->type,
            payload: [
                'type' => $message->type,
                'category' => $message->category,
                'priority' => $message->priority,
                'title' => $message->title,
                'body' => $message->body,
                'data' => $message->data,
                'notifiable_type' => $message->notifiableType,
                'notifiable_id' => $message->notifiableId,
                'company_id' => config('tenant.company_id'),
                'branch_id' => $message->branchId,
                'notification_id' => $notification->id,
                'sent_at' => now()->toIso8601String(),
            ],
        ));

        return $result->ok
            ? DeliveryResult::sent($result->provider)
            : DeliveryResult::failed($result->error ?? 'Webhook delivery failed.', $result->provider);
    }
}
