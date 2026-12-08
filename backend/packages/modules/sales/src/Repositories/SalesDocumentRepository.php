<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Repositories;

use App\Support\Modules\ModuleCache;
use Ibiz\Contracts\DataTransferObjects\DocumentDto;
use Ibiz\Contracts\Interfaces\DocumentRepositoryInterface;
use Ibiz\Modules\Sales\Models\SalesDocument;

/**
 * Sales-document repository implementing the cross-module contract (§8.4).
 *
 * Reads from the sales_documents table (company DB) and returns framework-free
 * DocumentDto instances. Caches results via ModuleCache (direct-cache §8.2).
 */
class SalesDocumentRepository implements DocumentRepositoryInterface
{
    private const CACHE_TTL = 3600;

    private const MODULE_KEY = 'sales';

    public function find(int|string $id, string $companyId): ?DocumentDto
    {
        $cacheKey = "document:{$id}";

        return ModuleCache::remember(self::MODULE_KEY, $cacheKey, self::CACHE_TTL, function () use ($id, $companyId) {
            $model = SalesDocument::query()->find($id);

            if (! $model) {
                return null;
            }

            return $this->toDto($model, $companyId);
        });
    }

    public function findByReference(string $referenceType, int|string $referenceId, string $companyId): ?DocumentDto
    {
        $cacheKey = "ref:{$referenceType}:{$referenceId}";

        return ModuleCache::remember(self::MODULE_KEY, $cacheKey, self::CACHE_TTL, function () use ($referenceType, $referenceId, $companyId) {
            $model = $this->queryByReference($referenceType, $referenceId);

            if (! $model) {
                return null;
            }

            return $this->toDto($model, $companyId);
        });
    }

    /**
     * Map a reference type to the appropriate lookup column.
     */
    protected function queryByReference(string $referenceType, int|string $referenceId): ?SalesDocument
    {
        return match ($referenceType) {
            'voucher', 'accounting' => SalesDocument::query()
                ->where('voucher_id', (string) $referenceId)
                ->first(),
            'parent', 'return' => SalesDocument::query()
                ->where('parent_document_id', (string) $referenceId)
                ->first(),
            default => SalesDocument::query()
                ->where('id', (string) $referenceId)
                ->first(),
        };
    }

    protected function toDto(SalesDocument $model, string $companyId): DocumentDto
    {
        return new DocumentDto(
            documentType: 'sales_document',
            documentId: (int) $model->getKey(),
            companyId: $companyId,
            data: [
                'document_number' => $model->document_number,
                'document_status' => $model->document_status,
                'total_amount' => $model->total_amount,
                'sales_document_type_id' => $model->sales_document_type_id,
            ],
        );
    }
}
