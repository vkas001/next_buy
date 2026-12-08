<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Support;

use Ibiz\Modules\Masters\Services\DocumentNumberService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Resolves a sales document number through the registry-driven numbering
 * engine (`DocumentNumberService`), keyed by the numbering type declared in
 * `payloads/numbering.yaml` (sales.invoice).
 *
 * When a company database predates the numbering catalog (no `numbering_types`
 * table or no synced type), it falls back to a per-fiscal-year sequential scan
 * so legacy environments keep working. Numbering errors that are NOT a missing
 * catalog entry (locked/inactive sequence, missing required scope) propagate.
 */
final class SalesNumberAllocator
{
    public function __construct(
        protected DocumentNumberService $documentNumber,
    ) {}

    /**
     * Allocate (consume) the next sales document number.
     *
     * @param  class-string<Model>  $model
     */
    public function allocate(
        string $numberingTypeKey,
        string $prefix,
        string $series,
        string $model,
        ?int $fiscalYearId,
        string $column,
        array $contextOverrides = [],
    ): string {
        $context = $this->context($numberingTypeKey, $prefix, $series, $model, $fiscalYearId, $contextOverrides);

        if ($this->catalogAvailable()) {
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
     * Read the number that would be issued next, without consuming it.
     *
     * @param  class-string<Model>  $model
     */
    public function preview(
        string $numberingTypeKey,
        string $prefix,
        string $series,
        string $model,
        ?int $fiscalYearId,
        string $column,
    ): string {
        $context = $this->context($numberingTypeKey, $prefix, $series, $model, $fiscalYearId);

        if ($this->catalogAvailable()) {
            try {
                return $this->documentNumber->previewNextNumber($context);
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
     * @return array<string, mixed>
     */
    private function context(
        string $numberingTypeKey,
        string $prefix,
        string $series,
        string $model,
        ?int $fiscalYearId,
        array $overrides = [],
    ): array {
        return array_merge([
            'numbering_type_key' => $numberingTypeKey,
            'branch_id' => config('tenant.branch_id'),
            'terminal_id' => config('tenant.terminal_id'),
            'fiscal_year_id' => $fiscalYearId,
            'series' => $series,
            'prefix' => $prefix,
            'sequence_format' => '{PREFIX}-{FY_YEAR}-{NUMBER}',
            'padding' => 5,
            'document_type' => $model,
        ], $overrides);
    }

    private function catalogAvailable(): bool
    {
        return Schema::connection('company')->hasTable('numbering_types')
            && Schema::connection('company')->hasTable('document_number_sequences');
    }

    /**
     * Legacy sequential fallback (pre-catalog company databases). Never consumes
     * a sequence — the scan is read-only.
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
