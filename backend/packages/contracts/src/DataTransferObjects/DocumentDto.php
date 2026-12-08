<?php

declare(strict_types=1);

namespace Ibiz\Contracts\DataTransferObjects;

use Ibiz\Contracts\Events\DocumentCreated;
use Ibiz\Contracts\Events\DocumentDeleted;

/**
 * A document reference passed across module boundaries.
 *
 * Documents are owned by the module that created them (e.g. sales_documents
 * by the sales module). Other modules reference them via {@see $referenceType}
 * + {@see $referenceId} symbolic IDs rather than database foreign keys
 * (Plan 8.1). Carried in {@see DocumentCreated} and
 * {@see DocumentDeleted}.
 */
final readonly class DocumentDto
{
    public function __construct(
        public string $documentType,
        public int|string $documentId,
        public string $companyId,
        public array $data = [],
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'document_type' => $this->documentType,
            'document_id' => $this->documentId,
            'company_id' => $this->companyId,
            'data' => $this->data,
        ];
    }

    /** @param array<string, mixed> $payload */
    public static function fromArray(array $payload): self
    {
        return new self(
            documentType: (string) ($payload['document_type'] ?? ''),
            documentId: $payload['document_id'],
            companyId: (string) ($payload['company_id'] ?? ''),
            data: (array) ($payload['data'] ?? []),
        );
    }
}
