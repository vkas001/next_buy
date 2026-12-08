<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Support;

/**
 * Outcome of a webhook send.
 */
final class WebhookResult
{
    private function __construct(
        public readonly bool $ok,
        public readonly string $provider,
        public readonly ?string $error = null,
    ) {}

    public static function sent(string $provider): self
    {
        return new self(true, $provider);
    }

    public static function failed(string $provider, string $error): self
    {
        return new self(false, $provider, $error);
    }
}
