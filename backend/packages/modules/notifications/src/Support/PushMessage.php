<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Support;

/**
 * An outbound push message targeting a single device token.
 */
final class PushMessage
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public readonly string $token,
        public readonly string $platform,
        public readonly ?string $title = null,
        public readonly ?string $body = null,
        public readonly array $data = [],
    ) {}
}
