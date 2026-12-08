<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Support;

/**
 * An outbound SMS.
 */
final class SmsMessage
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public readonly string $to,
        public readonly string $body,
        public readonly ?string $from = null,
        public readonly array $meta = [],
    ) {}
}
