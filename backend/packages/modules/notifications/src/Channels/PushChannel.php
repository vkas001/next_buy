<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Channels;

use Ibiz\Modules\Notifications\Contracts\NotificationChannel;
use Ibiz\Modules\Notifications\Models\NtfDeviceToken;
use Ibiz\Modules\Notifications\Models\NtfNotification;
use Ibiz\Modules\Notifications\Push\PushProviderRegistry;
use Ibiz\Modules\Notifications\Support\DeliveryResult;
use Ibiz\Modules\Notifications\Support\NotificationMessage;
use Ibiz\Modules\Notifications\Support\PushMessage;

/**
 * Push channel: resolves the notifiable's active device tokens and sends each
 * one through the resolved push provider. A notifiable without tokens is
 * skipped, not failed. The provider registry is a seam (log/fcm/apns).
 */
final class PushChannel implements NotificationChannel
{
    public function __construct(private readonly PushProviderRegistry $registry) {}

    public function key(): string
    {
        return 'push';
    }

    public function deliver(NotificationMessage $message, NtfNotification $notification): DeliveryResult
    {
        if ($message->notifiableType !== 'user' || $message->notifiableId === null) {
            return DeliveryResult::skipped('Push is only supported for user notifiables.');
        }

        $tokens = NtfDeviceToken::query()
            ->where('is_active', true)
            ->where('user_id', $message->notifiableId)
            ->get();

        if ($tokens->isEmpty()) {
            return DeliveryResult::skipped('No active device tokens.');
        }

        $data = [
            'type' => (string) $notification->type,
            'entity' => (string) ($message->data['entity'] ?? ''),
            'id' => (string) ($message->data['id'] ?? ''),
            'company_id' => (string) (config('tenant.company_id') ?? ''),
            'branch_id' => (string) ($message->branchId ?? ''),
        ];

        $provider = $this->registry->resolve();
        $sent = 0;
        $error = null;

        foreach ($tokens as $token) {
            $result = $provider->send(new PushMessage(
                token: (string) $token->device_token,
                platform: (string) $token->platform,
                title: $message->title,
                body: $message->body,
                data: $data,
            ));

            if ($result->ok) {
                $sent++;
            } else {
                $error = $result->error;
            }
        }

        if ($sent > 0) {
            return DeliveryResult::sent($provider->key());
        }

        return DeliveryResult::failed($error ?? 'Push delivery failed.', $provider->key());
    }
}
