<?php

declare(strict_types=1);

namespace Ibiz\Contracts\Events;

use Ibiz\Contracts\DataTransferObjects\DocumentDto;

/**
 * Dispatched by the owning module when a document is created (Plan 8.3).
 *
 * The shell broadcasts this event; any installed module can subscribe
 * via `Event::listen(DocumentCreated::class, ...)` in its ServiceProvider.
 *
 * @see DocumentDto
 */
final readonly class DocumentCreated
{
    /**
     * @param  string  $documentType  Module-scoped document type key (e.g. 'sales_invoice', 'sales_quote', 'purchase_order')
     * @param  int|string  $documentId  Primary key of the document in the owning module's table
     * @param  string  $companyId  Company the document belongs to
     * @param  array<string, mixed>  $data  Optional payload (document_number, total_amount, etc.)
     */
    public function __construct(
        public string $documentType,
        public int|string $documentId,
        public string $companyId,
        public array $data = [],
    ) {}

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return [
            'event' => 'document.created',
            'document_type' => $this->documentType,
            'document_id' => $this->documentId,
            'company_id' => $this->companyId,
            'data' => $this->data,
        ];
    }
}
