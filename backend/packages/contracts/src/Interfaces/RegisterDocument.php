<?php

declare(strict_types=1);

namespace Ibiz\Contracts\Interfaces;

use Ibiz\Contracts\DataTransferObjects\DocumentDto;

/**
 * Composition seam: register a financial/business document in the core module
 * that owns it, without a direct model/table dependency.
 *
 * Implemented by a core module (e.g. sales) and consumed by verticals so their
 * documents participate in the platform's numbering + reporting.
 */
interface RegisterDocument
{
    /**
     * @param  string  $documentType  Module-scoped type key (e.g. 'sales_invoice')
     * @param  string  $companyId  Active company id
     * @param  array<string, mixed>  $data  Non-secret document attributes
     */
    public function register(string $documentType, string $companyId, array $data = []): DocumentDto;
}
