<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Support;

/**
 * Outcome of a single channel delivery attempt.
 */
final class DeliveryResult
{
    private function __construct(
        public readonly string $status,
        public readonly ?string $provider = null,
        public readonly ?string $error = null,
    ) {}

    public static function sent(?string $provider = null): self
    {
        return new self('sent', $provider);
    }

    public static function skipped(?string $reason = null): self
    {
        return new self('skipped', null, $reason);
    }

    public static function failed(string $error, ?string $provider = null): self
    {
        return new self('failed', $provider, $error);
    }
}
