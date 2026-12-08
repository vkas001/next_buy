<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Services;

use Ibiz\Modules\Notifications\Contracts\NotificationChannel;

/**
 * The delivery-provider registry. Channels are keyed and extensible; a module
 * or the app can register an additional provider (SMS/WhatsApp/push) without
 * changing the dispatcher.
 */
final class NotificationChannelRegistry
{
    /** @var array<string, NotificationChannel> */
    private array $channels = [];

    public function register(NotificationChannel $channel): void
    {
        $this->channels[$channel->key()] = $channel;
    }

    public function has(string $key): bool
    {
        return isset($this->channels[$key]);
    }

    public function get(string $key): ?NotificationChannel
    {
        return $this->channels[$key] ?? null;
    }

    /**
     * @return array<string, NotificationChannel>
     */
    public function all(): array
    {
        return $this->channels;
    }
}
