<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Support;

use Ibiz\Modules\Masters\Services\DocumentNumberService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Resolves a purchase document number through the registry-driven numbering
 * engine (`DocumentNumberService`), keyed by the numbering type declared in
 * `payloads/numbering.yaml` (purchase.bill / purchase.return / purchase.payment).
 *
 * When a company database predates the numbering catalog (no `numbering_types`
 * table or no synced type), it falls back to a per-fiscal-year sequential scan
 * so legacy environments keep working. Numbering errors that are NOT a missing
 * catalog entry (locked/inactive sequence, missing required scope) propagate.
 */
final class PurchaseNumberAllocator
{
    public function __construct(
        protected DocumentNumberService $documentNumber,
    ) {}

    /**
     * @param  class-string<Model>  $model
     */
    public function allocate(
        string $numberingTypeKey,
        string $prefix,
        string $series,
        string $model,
        ?int $fiscalYearId,
        string $column,
    ): string {
        $context = [
            'numbering_type_key' => $numberingTypeKey,
            'branch_id' => config('tenant.branch_id'),
            'terminal_id' => config('tenant.terminal_id'),
            'fiscal_year_id' => $fiscalYearId,
            'series' => $series,
            'prefix' => $prefix,
            'sequence_format' => '{PREFIX}-{FY_YEAR}-{NUMBER}',
            'padding' => 5,
            'document_type' => $model,
        ];

        if (Schema::connection('company')->hasTable('numbering_types')
            && Schema::connection('company')->hasTable('document_number_sequences')) {
            try {
                return $this->documentNumber->allocate($context);
            } catch (ValidationException $e) {
                if (! array_key_exists('numbering_type_key', $e->errors())) {
                    throw $e;
                }
                // Catalog not synced on this company database — legacy fallback.
            }
        }

        return $this->nextSequentialNumber($prefix, $model, $fiscalYearId, $column);
    }

    /**
     * Legacy sequential fallback (pre-catalog company databases).
     *
     * @param  class-string<Model>  $model
     */
    private function nextSequentialNumber(string $prefix, string $model, ?int $fiscalYearId, string $column): string
    {
        $numberPrefix = $prefix.'-'.($fiscalYearId ?? 0).'-';
        $last = $model::query()
            ->where('fiscal_year_id', $fiscalYearId)
            ->where($column, 'like', $numberPrefix.'%')
            ->orderByDesc($column)
            ->value($column);

        $sequence = 1;

        if (is_string($last) && preg_match('/(\d+)$/', $last, $matches) === 1) {
            $sequence = (int) $matches[1] + 1;
        }

        do {
            $candidate = $numberPrefix.str_pad((string) $sequence, 5, '0', STR_PAD_LEFT);
            $exists = $model::query()
                ->where('fiscal_year_id', $fiscalYearId)
                ->where($column, $candidate)
                ->exists();
            $sequence++;
        } while ($exists);

        return $candidate;
    }
}
