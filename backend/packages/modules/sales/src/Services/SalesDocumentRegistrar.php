<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Services;

use Ibiz\Contracts\DataTransferObjects\DocumentDto;
use Ibiz\Contracts\Interfaces\RegisterDocument;

/**
 * Adapter exposing sales document creation through the `RegisterDocument`
 * composition contract so verticals/packs register their documents via the
 * core numbering + reporting pipeline.
 *
 * `$data` accepts `attributes` (sales document attributes), `items` (lines)
 * and `created_by` (user id).
 */
class SalesDocumentRegistrar implements RegisterDocument
{
    public function __construct(
        private readonly SalesDocumentService $documents,
    ) {}

    public function register(string $documentType, string $companyId, array $data = []): DocumentDto
    {
        $attributes = (array) ($data['attributes'] ?? []);
        $items = (array) ($data['items'] ?? []);
        $userId = (int) ($data['created_by'] ?? 0);

        $document = $this->documents->create($attributes, $items, $userId);

        return new DocumentDto(
            documentType: $documentType,
            documentId: (int) $document->getKey(),
            companyId: $companyId,
            data: ['number' => $document->getAttribute('document_number')],
        );
    }
}
