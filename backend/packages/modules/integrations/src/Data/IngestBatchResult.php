<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Data;

/**
 * The result of an ingest batch.
 */
final readonly class IngestBatchResult
{
    /** @param list<IngestItemResult> $items */
    public function __construct(public array $items) {}

    public function countByStatus(string $status): int
    {
        return count(array_filter($this->items, static fn (IngestItemResult $item): bool => $item->status === $status));
    }

    /** @return list<array{external_punch_id: string|null, status: string, reason: string|null}> */
    public function toArray(): array
    {
        return array_map(static fn (IngestItemResult $item): array => $item->toArray(), $this->items);
    }
}
