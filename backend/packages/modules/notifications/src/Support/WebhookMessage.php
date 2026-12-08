<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Support;

/**
 * An outbound webhook delivery. `event` is the notification type; `payload` is
 * the (already sanitized) body merged under the event key.
 */
final class WebhookMessage
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly string $event,
        public readonly array $payload = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_merge(['event' => $this->event], $this->payload);
    }
}
