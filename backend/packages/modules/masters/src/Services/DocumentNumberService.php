<?php

namespace Ibiz\Modules\Masters\Services;

use Ibiz\Modules\Masters\Models\DocumentNumberEvent;
use Ibiz\Modules\Masters\Models\DocumentNumberSequence;
use Ibiz\Modules\Masters\Models\NumberingType;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Document numbering engine.
 *
 * Types come from the NumberingType catalog (module manifests) — this service
 * hardcodes no document family. Allocation is transactional and row-locked so a
 * terminal's numbers are gapless and unique; every allocation appends an
 * immutable DocumentNumberEvent, which is the audit trail for CBMS/Annex 5.
 *
 * @phpstan-type NumberingContext array{
 *     numbering_type_key: string,
 *     branch_id?: int|string|null,
 *     terminal_id?: int|string|null,
 *     fiscal_year_id?: int|string|null,
 *     series?: string|null,
 *     prefix?: string|null,
 *     suffix?: string|null,
 *     sequence_format?: string|null,
 *     padding?: int|null,
 *     document_type?: string|null,
 *     document_id?: int|null,
 *     device_issued_at?: string|null,
 *     tokens?: array<string, string>
 * }
 */
class DocumentNumberService
{
    /**
     * Read the number that would be issued next, without consuming it.
     *
     * @param  NumberingContext  $context
     */
    public function previewNextNumber(array $context): string
    {
        $type = $this->resolveType($context);
        $sequence = $this->resolveOrProvisionSequence($type, $context, true, false);

        return $this->formatNumber($sequence, $context, (int) $sequence->next_number);
    }

    /**
     * Allocate (consume) the next number and record the issuance event.
     *
     * @param  NumberingContext  $context
     */
    public function allocate(array $context): string
    {
        try {
            return $this->allocateOnce($context);
        } catch (UniqueConstraintViolationException $e) {
            // Two terminals raced to provision the same scope row; the loser
            // retries against the row the winner just created (its lock now
            // serialises the increment). Numbers are still never duplicated.
            return $this->allocateOnce($context);
        }
    }

    /**
     * @param  NumberingContext  $context
     */
    private function allocateOnce(array $context): string
    {
        return DB::transaction(function () use ($context): string {
            $type = $this->resolveType($context);
            $sequence = $this->resolveOrProvisionSequence($type, $context, true, true);

            if (! $sequence->is_active) {
                throw ValidationException::withMessages([
                    'document_number_sequence' => ["The sequence for [{$type->key}] is inactive."],
                ]);
            }

            if ($sequence->is_locked) {
                throw ValidationException::withMessages([
                    'document_number_sequence' => ["The sequence for [{$type->key}] is locked (fiscal year closed)."],
                ]);
            }

            $value = (int) $sequence->next_number;
            $number = $this->formatNumber($sequence, $context, $value);

            // Consume before the caller prints: a crash between consume and
            // print burns one number (recorded below) instead of risking reuse.
            $sequence->next_number = $value + 1;
            $sequence->last_generated_no = $number;
            $sequence->save();

            DocumentNumberEvent::create([
                'sequence_id' => $sequence->id,
                'number_value' => $value,
                'issue_guard' => $sequence->id.':'.$value,
                'invoice_number' => $number,
                'numbering_type_key' => $type->key,
                'document_type' => $context['document_type'] ?? null,
                'document_id' => $context['document_id'] ?? null,
                'status' => DocumentNumberEvent::STATUS_ISSUED,
                'issued_at' => now(),
                'device_issued_at' => $context['device_issued_at'] ?? null,
            ]);

            return $number;
        });
    }

    /**
     * Backwards-compatible alias for allocate().
     *
     * @param  NumberingContext  $context
     */
    public function consumeNextNumber(array $context): string
    {
        return $this->allocate($context);
    }

    /**
     * Fiscal-year rollover (Shrawan 1): clone every active sequence into the
     * incoming fiscal year starting at 1, then lock the outgoing year's rows so
     * no further allocation can touch them (reprints still resolve them).
     *
     * @return array{created: int, locked: int}
     */
    public function rolloverFiscalYear(?int $fromFiscalYearId, int $toFiscalYearId): array
    {
        return DB::transaction(function () use ($fromFiscalYearId, $toFiscalYearId): array {
            $created = 0;
            $locked = 0;

            $sequences = DocumentNumberSequence::query()
                ->where('fiscal_year_id', $fromFiscalYearId)
                ->where('is_locked', false)
                ->get();

            foreach ($sequences as $sequence) {
                $next = DocumentNumberSequence::query()->firstOrCreate(
                    [
                        'numbering_type_id' => $sequence->numbering_type_id,
                        'branch_id' => $sequence->branch_id,
                        'terminal_id' => $sequence->terminal_id,
                        'fiscal_year_id' => $toFiscalYearId,
                        'series' => $sequence->series,
                    ],
                    [
                        'prefix' => $sequence->prefix,
                        'suffix' => $sequence->suffix,
                        'sequence_format' => $sequence->sequence_format,
                        'next_number' => 1,
                        'padding' => $sequence->padding,
                        'reset_period' => $sequence->reset_period,
                        'is_locked' => false,
                        'is_active' => $sequence->is_active,
                    ]
                );

                if ($next->wasRecentlyCreated) {
                    $created++;
                }

                $sequence->update(['is_locked' => true]);
                $locked++;
            }

            return ['created' => $created, 'locked' => $locked];
        });
    }

    /**
     * Append a cancellation for an issued number (the number stays consumed).
     */
    public function cancel(string $invoiceNumber, ?string $reason = null): DocumentNumberEvent
    {
        $original = DocumentNumberEvent::query()
            ->where('invoice_number', $invoiceNumber)
            ->where('status', DocumentNumberEvent::STATUS_ISSUED)
            ->latest('id')
            ->first();

        if (! $original) {
            throw ValidationException::withMessages([
                'invoice_number' => ["No issued number [{$invoiceNumber}] was found to cancel."],
            ]);
        }

        return DocumentNumberEvent::create([
            'sequence_id' => $original->sequence_id,
            'number_value' => $original->number_value,
            'invoice_number' => $original->invoice_number,
            'numbering_type_key' => $original->numbering_type_key,
            'document_type' => $original->document_type,
            'document_id' => $original->document_id,
            'status' => DocumentNumberEvent::STATUS_CANCELLED,
            'refund_of' => $original->invoice_number,
            'issued_at' => now(),
        ]);
    }

    /**
     * Record a credit/debit note issuance that references an original number.
     */
    public function recordCreditNote(
        DocumentNumberSequence $sequence,
        int $numberValue,
        string $invoiceNumber,
        string $originalInvoiceNumber,
        ?string $documentType = null,
        ?int $documentId = null,
    ): DocumentNumberEvent {
        return DocumentNumberEvent::create([
            'sequence_id' => $sequence->id,
            'number_value' => $numberValue,
            'invoice_number' => $invoiceNumber,
            'numbering_type_key' => $sequence->numberingType?->key,
            'document_type' => $documentType,
            'document_id' => $documentId,
            'status' => DocumentNumberEvent::STATUS_CREDIT_NOTE,
            'refund_of' => $originalInvoiceNumber,
            'issued_at' => now(),
        ]);
    }

    /**
     * @param  NumberingContext  $context
     */
    private function resolveType(array $context): NumberingType
    {
        $key = trim((string) ($context['numbering_type_key'] ?? ''));

        $type = $key === '' ? null : NumberingType::query()->where('key', $key)->where('is_active', true)->first();

        if (! $type) {
            throw ValidationException::withMessages([
                'numbering_type_key' => ["Unknown or inactive numbering type [{$key}]."],
            ]);
        }

        return $type;
    }

    /**
     * Find the most specific sequence row for the context, provisioning one from
     * the type defaults when none exists yet.
     *
     * @param  NumberingContext  $context
     */
    private function resolveOrProvisionSequence(
        NumberingType $type,
        array $context,
        bool $lock,
        bool $provision,
    ): DocumentNumberSequence {
        [$branchId, $terminalId, $fiscalYearId, $series] = $this->scopeValues($type, $context);

        foreach ($this->candidateScopes($type, $branchId, $terminalId, $fiscalYearId) as $scope) {
            $query = DocumentNumberSequence::query()
                ->where('numbering_type_id', $type->id)
                ->where('scope_key', DocumentNumberSequence::scopeKeyFor($type->id, $scope[0], $scope[1], $scope[2], $series));

            if ($lock) {
                $query->lockForUpdate();
            }

            $sequence = $query->first();

            if ($sequence) {
                return $sequence;
            }
        }

        if (! $provision) {
            // Preview before anything exists: synthesise an unsaved row so the
            // formatting can be shown without writing to the database.
            return $this->newSequence($type, $context, $branchId, $terminalId, $fiscalYearId, $series);
        }

        $sequence = $this->newSequence($type, $context, $branchId, $terminalId, $fiscalYearId, $series);
        $sequence->save();

        return $sequence;
    }

    /**
     * Apply the type's declared dimensions to the context. A declared dimension
     * that is absent from the context is left null (wildcard) unless the type is
     * `required`, in which case it is an error.
     *
     * @param  NumberingContext  $context
     * @return array{0: int|string|null, 1: int|string|null, 2: int|string|null, 3: string|null}
     */
    private function scopeValues(NumberingType $type, array $context): array
    {
        $dimensions = $type->scopeDimensions();

        $pick = function (string $dimension, string $key) use ($dimensions, $type, $context) {
            if (! in_array($dimension, $dimensions, true)) {
                return null;
            }

            $value = $context[$key] ?? null;

            if ($value === null && $type->required) {
                throw ValidationException::withMessages([
                    'document_number_sequence' => ["The [{$type->key}] sequence requires a {$key}."],
                ]);
            }

            return $value;
        };

        return [
            $pick('branch', 'branch_id'),
            $pick('terminal', 'terminal_id'),
            $pick('fiscal_year', 'fiscal_year_id'),
            $context['series'] ?? null,
        ];
    }

    /**
     * Most-specific scope first, then wildcard fallbacks for non-required types.
     *
     * @return array<int, array{0: int|string|null, 1: int|string|null, 2: int|string|null}>
     */
    private function candidateScopes(
        NumberingType $type,
        int|string|null $branchId,
        int|string|null $terminalId,
        int|string|null $fiscalYearId,
    ): array {
        $candidates = [[$branchId, $terminalId, $fiscalYearId]];

        if ($type->required) {
            return $candidates;
        }

        if ($branchId !== null) {
            $candidates[] = [null, $terminalId, $fiscalYearId];
        }

        if ($terminalId !== null) {
            $candidates[] = [$branchId, null, $fiscalYearId];
        }

        if ($branchId !== null && $terminalId !== null) {
            $candidates[] = [null, null, $fiscalYearId];
        }

        if ($fiscalYearId !== null) {
            $candidates[] = [$branchId, $terminalId, null];
        }

        return $candidates;
    }

    /**
     * @param  NumberingContext  $context
     */
    private function newSequence(
        NumberingType $type,
        array $context,
        int|string|null $branchId,
        int|string|null $terminalId,
        int|string|null $fiscalYearId,
        ?string $series,
    ): DocumentNumberSequence {
        return new DocumentNumberSequence([
            'numbering_type_id' => $type->id,
            'branch_id' => $branchId,
            'terminal_id' => $terminalId,
            'fiscal_year_id' => $fiscalYearId,
            'series' => $series,
            'prefix' => $context['prefix'] ?? null,
            'suffix' => $context['suffix'] ?? null,
            'sequence_format' => $context['sequence_format'] ?? $type->default_format,
            'next_number' => 1,
            'padding' => (int) ($context['padding'] ?? $type->default_padding),
            'reset_period' => $context['reset_period'] ?? $type->reset_period,
            'is_locked' => false,
            'is_active' => true,
        ]);
    }

    /**
     * @param  NumberingContext  $context
     */
    private function formatNumber(DocumentNumberSequence $sequence, array $context, int $value): string
    {
        $padded = str_pad((string) $value, max((int) $sequence->padding, 1), '0', STR_PAD_LEFT);

        return $this->resolveTokens((string) $sequence->sequence_format, $sequence, $padded, $context);
    }

    /**
     * @param  NumberingContext  $context
     */
    private function resolveTokens(string $format, DocumentNumberSequence $sequence, string $paddedNumber, array $context): string
    {
        try {
            $sequence->loadMissing(['branch', 'terminal', 'fiscalYear']);
        } catch (\Throwable) {
            // A partially provisioned company database may lack the branches /
            // terminals / fiscal_years tables. Formatting still works; the
            // affected tokens simply resolve to empty.
        }

        $fy = $sequence->fiscalYear;
        $branch = $sequence->branch;
        $terminal = $sequence->terminal;
        $companyId = (int) config('tenant.company_id');

        $tokens = [
            '{NUMBER}' => $paddedNumber,
            '{PREFIX}' => $sequence->prefix ?? '',
            '{SUFFIX}' => $sequence->suffix ?? '',
            '{SERIES}' => $sequence->series ?? '',
            '{YEAR}' => now()->format('Y'),
            '{YYYY}' => now()->format('Y'),
            '{YY}' => now()->format('y'),
            '{MONTH}' => now()->format('m'),
            '{MM}' => now()->format('m'),
            '{DAY}' => now()->format('d'),
            '{DD}' => now()->format('d'),
            '{FY_CODE}' => $fy?->code ?? '',
            '{FY_YEAR}' => $fy?->start_date?->format('Y') ?? '',
            '{FY_START}' => $fy?->start_date?->format('Y') ?? '',
            '{FY_END}' => $fy?->end_date?->format('Y') ?? '',
            '{FY_START_SHORT}' => $fy?->start_date?->format('y') ?? '',
            '{FY_END_SHORT}' => $fy?->end_date?->format('y') ?? '',
            '{FY_BS}' => $this->extractBsYearCode($fy),
            '{BRANCH_CODE}' => $branch?->code ?? $branch?->name ?? '',
            '{BRANCH_ID}' => (string) ($sequence->branch_id ?? ''),
            '{TERMINAL_CODE}' => $terminal?->terminal_code ?? $terminal?->name ?? '',
            '{TERMINAL_ID}' => (string) ($sequence->terminal_id ?? ''),
            '{COMPANY_ID}' => (string) ($companyId ?: ''),
            '{COMPANY_CODE}' => (string) config('tenant.company_code', ''),
        ];

        if (isset($context['tokens']) && is_array($context['tokens'])) {
            $tokens = array_merge($tokens, $context['tokens']);
        }

        $number = str_replace(array_keys($tokens), array_values($tokens), $format);

        // An unresolved token resolves to '' and leaves the separator that
        // surrounded it, so `{BRANCH_CODE}-{TERMINAL_CODE}-{FY_CODE}-{NUMBER}`
        // with no branch/terminal would render as `Head Office--FY-0001`.
        // Collapse runs of separators and trim the edges. Internal single
        // separators inside a resolved code (e.g. `HO-NORTH`) are untouched.
        $number = preg_replace('/-{2,}/', '-', $number) ?? $number;

        return trim($number, '-');
    }

    private function extractBsYearCode(mixed $fy): string
    {
        if (! $fy) {
            return '';
        }

        $name = $fy->name ?? '';

        if (! preg_match_all('/\d{2,4}/', (string) $name, $matches)) {
            return '';
        }

        $years = array_values(array_unique($matches[0]));

        if ($years === []) {
            return '';
        }

        $start = (string) (int) $years[0];
        $end = isset($years[1]) ? (string) (int) $years[1] : '';
        $startShort = strlen($start) > 2 ? substr($start, -2) : $start;
        $endShort = $end !== '' ? (strlen($end) > 2 ? substr($end, -2) : $end) : '';

        return $endShort !== '' ? "{$startShort}-{$endShort}" : $startShort;
    }
}
