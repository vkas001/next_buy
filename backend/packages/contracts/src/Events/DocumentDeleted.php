<?php

declare(strict_types=1);

namespace Ibiz\Contracts\Events;

/**
 * Dispatched when a document is deleted (Plan 8.3).
 *
 * The shell broadcasts this event; any installed module can subscribe
 * via `Event::listen(DocumentDeleted::class, ...)` in its ServiceProvider.
 */
final readonly class DocumentDeleted
{
    /**
     * @param  string  $documentType  Module-scoped document type key
     * @param  int|string  $documentId  Primary key of the deleted document
     * @param  string  $companyId  Company the document belonged to
     */
    public function __construct(
        public string $documentType,
        public int|string $documentId,
        public string $companyId,
    ) {}

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return [
            'event' => 'document.deleted',
            'document_type' => $this->documentType,
            'document_id' => $this->documentId,
            'company_id' => $this->companyId,
        ];
    }
}
