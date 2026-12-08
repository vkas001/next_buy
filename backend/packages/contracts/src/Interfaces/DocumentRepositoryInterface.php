<?php

declare(strict_types=1);

namespace Ibiz\Contracts\Interfaces;

use Ibiz\Contracts\DataTransferObjects\DocumentDto;

/**
 * Interface for reading a document that belongs to another module.
 *
 * Modules implement this interface to allow other modules to read their
 * documents without a direct model import. The shell discovers the correct
 * implementation by module key (via the ModuleApi gateway, Plan 8.5).
 *
 * @see DocumentDto
 */
interface DocumentRepositoryInterface
{
    /**
     * Find a document by its primary key.
     *
     * @param  int|string  $id  Document primary key in the owning module's table
     * @param  string  $companyId  Company scope
     * @return DocumentDto|null Null when the document does not exist or is not accessible
     */
    public function find(int|string $id, string $companyId): ?DocumentDto;

    /**
     * Find a document by a symbolic reference (reference_type + reference_id).
     *
     * @param  string  $referenceType  The type of reference (e.g. 'sales_document', 'purchase_order')
     * @param  int|string  $referenceId  The reference identifier
     * @param  string  $companyId  Company scope
     * @return DocumentDto|null Null when the document does not exist or is not accessible
     */
    public function findByReference(string $referenceType, int|string $referenceId, string $companyId): ?DocumentDto;
}
