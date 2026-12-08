<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Data;

/**
 * Per-item result of an ingest batch (the response vocabulary of §6.4).
 */
final readonly class IngestItemResult
{
    public function __construct(
        public ?string $externalPunchId,
        public string $status,
        public ?string $reason = null,
    ) {}

    /** @return array{external_punch_id: string|null, status: string, reason: string|null} */
    public function toArray(): array
    {
        return [
            'external_punch_id' => $this->externalPunchId,
            'status' => $this->status,
            'reason' => $this->reason,
        ];
    }
}
