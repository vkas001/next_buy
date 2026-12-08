<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Support;

/**
 * Outcome of a push send.
 */
final class PushResult
{
    private function __construct(
        public readonly bool $ok,
        public readonly string $provider,
        public readonly ?string $messageId = null,
        public readonly ?string $error = null,
    ) {}

    public static function sent(string $provider, ?string $messageId = null): self
    {
        return new self(true, $provider, $messageId);
    }

    public static function failed(string $provider, string $error): self
    {
        return new self(false, $provider, null, $error);
    }
}
