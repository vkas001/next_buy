<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Services;

use Ibiz\Modules\Notifications\Models\NtfDelivery;
use Ibiz\Modules\Notifications\Models\NtfNotification;
use Ibiz\Modules\Notifications\Models\NtfSetting;
use Ibiz\Modules\Notifications\Support\DeliveryResult;
use Ibiz\Modules\Notifications\Support\NotificationMessage;
use Ibiz\Modules\Notifications\Support\PayloadSanitizer;
use Illuminate\Support\Facades\Log;

/**
 * The single fan-out point: resolves the type catalog, sanitizes the payload,
 * honours per-notifiable opt-out, dedupes bursts, persists the in-app record and
 * logs one delivery row per channel.
 */
final class NotificationDispatcher
{
    public function __construct(
        private readonly NotificationTypeCatalog $catalog,
        private readonly NotificationChannelRegistry $registry,
    ) {}

    /**
     * @param  array<string, mixed>  $options  title, body, data, notifiable_type,
     *                                         notifiable_id, branch_id, dedupe_key, channels
     */
    public function dispatch(string $type, array $options = []): ?NtfNotification
    {
        $definition = $this->catalog->for($type);

        $notifiableType = $options['notifiable_type'] ?? null;
        $notifiableId = $options['notifiable_id'] ?? null;
        $dedupeKey = $options['dedupe_key'] ?? null;

        if ($this->isDuplicate($definition['dedupeWindowSeconds'], $type, $notifiableType, $notifiableId, $dedupeKey)) {
            return null;
        }

        $message = new NotificationMessage(
            type: $type,
            category: $definition['category'],
            priority: $definition['priority'],
            title: $options['title'] ?? null,
            body: $options['body'] ?? null,
            data: PayloadSanitizer::sanitize((array) ($options['data'] ?? [])),
            notifiableType: $notifiableType,
            notifiableId: $notifiableId,
            branchId: isset($options['branch_id']) ? (int) $options['branch_id'] : null,
            dedupeKey: $dedupeKey,
        );

        $notification = NtfNotification::query()->create([
            'type' => $message->type,
            'category' => $message->category,
            'priority' => $message->priority,
            'notifiable_type' => $message->notifiableType,
            'notifiable_id' => $message->notifiableId,
            'branch_id' => $message->branchId,
            'title' => $message->title,
            'body' => $message->body,
            'data' => $message->data,
            'dedupe_key' => $message->dedupeKey,
        ]);

        $channels = $options['channels'] ?? $definition['channels'];

        foreach ($channels as $channelKey) {
            $this->deliver($channelKey, $message, $notification);
        }

        return $notification;
    }

    private function deliver(string $channelKey, NotificationMessage $message, NtfNotification $notification): void
    {
        if (! $this->isChannelEnabled($channelKey, $message)) {
            $this->record($notification, $channelKey, DeliveryResult::skipped('Channel disabled by preference.'));

            return;
        }

        $channel = $this->registry->get($channelKey);

        if (! $channel) {
            $this->record($notification, $channelKey, DeliveryResult::skipped('No provider registered.'));

            return;
        }

        try {
            $result = $channel->deliver($message, $notification);
        } catch (\Throwable $e) {
            Log::error('Notification channel threw', ['channel' => $channelKey, 'type' => $message->type]);
            $result = DeliveryResult::failed('Channel delivery failed.', $channelKey);
        }

        $this->record($notification, $channelKey, $result);
    }

    private function record(NtfNotification $notification, string $channel, DeliveryResult $result): void
    {
        NtfDelivery::query()->create([
            'notification_id' => $notification->id,
            'channel' => $channel,
            'provider' => $result->provider,
            'status' => $result->status,
            'error' => $result->error,
            'sent_at' => $result->status === 'sent' ? now() : null,
        ]);
    }

    public function isChannelEnabled(string $channel, NotificationMessage $message): bool
    {
        if ($message->notifiableType === null || $message->notifiableId === null) {
            return true;
        }

        $setting = NtfSetting::query()
            ->where('notifiable_type', $message->notifiableType)
            ->where('notifiable_id', $message->notifiableId)
            ->where('category', $message->category)
            ->where('channel', $channel)
            ->first();

        return $setting?->enabled ?? true;
    }

    private function isDuplicate(
        ?int $windowSeconds,
        string $type,
        ?string $notifiableType,
        int|string|null $notifiableId,
        ?string $dedupeKey,
    ): bool {
        if ($windowSeconds === null || $notifiableType === null || $notifiableId === null) {
            return false;
        }

        $query = NtfNotification::query()
            ->where('type', $type)
            ->where('notifiable_type', $notifiableType)
            ->where('notifiable_id', $notifiableId)
            ->where('created_at', '>=', now()->subSeconds($windowSeconds));

        if ($dedupeKey !== null) {
            $query->where('dedupe_key', $dedupeKey);
        }

        return $query->exists();
    }
}
