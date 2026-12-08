<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Support;

/**
 * Immutable, sanitized notification payload handed to channels.
 */
final class NotificationMessage
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public readonly string $type,
        public readonly string $category,
        public readonly string $priority,
        public readonly ?string $title,
        public readonly ?string $body,
        public readonly array $data,
        public readonly ?string $notifiableType,
        public readonly int|string|null $notifiableId,
        public readonly ?int $branchId = null,
        public readonly ?string $dedupeKey = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'category' => $this->category,
            'priority' => $this->priority,
            'title' => $this->title,
            'body' => $this->body,
            'data' => $this->data,
            'notifiable_type' => $this->notifiableType,
            'notifiable_id' => $this->notifiableId,
            'branch_id' => $this->branchId,
            'dedupe_key' => $this->dedupeKey,
        ];
    }
}
