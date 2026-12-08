<?php

namespace Ibiz\Modules\Masters\Services;

use Ibiz\Modules\Masters\Models\DocumentNumberEvent;
use Ibiz\Modules\Masters\Models\DocumentNumberSequence;
use Ibiz\Modules\Masters\Models\NumberingType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Document number sequence configuration (list/filter/create/update/delete).
 *
 * The runtime allocation engine lives in DocumentNumberService; this service
 * only manages the configured rows, resolved against the active company DB.
 */
class DocumentNumberSequenceService
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function listing(array $filters = []): Collection
    {
        return $this->query($filters)
            ->withCount('events')
            ->get();
    }

    /**
     * The numbering type catalog (from module manifests).
     *
     * @return Collection<int, NumberingType>
     */
    public function types(): Collection
    {
        return NumberingType::query()
            ->where('is_active', true)
            ->orderBy('module_key')
            ->orderBy('key')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): DocumentNumberSequence
    {
        $type = $this->resolveType($data);

        return DocumentNumberSequence::create([
            'numbering_type_id' => $type->id,
            'branch_id' => $data['branch_id'] ?? null,
            'terminal_id' => $data['terminal_id'] ?? null,
            'fiscal_year_id' => $data['fiscal_year_id'] ?? null,
            'series' => $data['series'] ?? null,
            'prefix' => $data['prefix'] ?? null,
            'suffix' => $data['suffix'] ?? null,
            'sequence_format' => $data['sequence_format'] ?? $type->default_format,
            'next_number' => (int) ($data['next_number'] ?? 1),
            'padding' => (int) ($data['padding'] ?? $type->default_padding),
            'reset_period' => $data['reset_period'] ?? $type->reset_period,
            'is_locked' => (bool) ($data['is_locked'] ?? false),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(DocumentNumberSequence $sequence, array $data): DocumentNumberSequence
    {
        $type = $this->resolveType($data);

        $sequence->fill([
            'numbering_type_id' => $type->id,
            'branch_id' => $data['branch_id'] ?? null,
            'terminal_id' => $data['terminal_id'] ?? null,
            'fiscal_year_id' => $data['fiscal_year_id'] ?? null,
            'series' => $data['series'] ?? null,
            'prefix' => $data['prefix'] ?? null,
            'suffix' => $data['suffix'] ?? null,
            'sequence_format' => $data['sequence_format'] ?? $sequence->sequence_format,
            'next_number' => (int) ($data['next_number'] ?? $sequence->next_number),
            'padding' => (int) ($data['padding'] ?? $sequence->padding),
            'reset_period' => $data['reset_period'] ?? $sequence->reset_period,
            'is_locked' => (bool) ($data['is_locked'] ?? $sequence->is_locked),
            'is_active' => (bool) ($data['is_active'] ?? $sequence->is_active),
        ]);

        $sequence->save();

        return $sequence->refresh();
    }

    public function delete(DocumentNumberSequence $sequence): void
    {
        $sequence->delete();
    }

    /**
     * Count of issued numbers for a sequence (audit visibility).
     */
    public function issuedCount(DocumentNumberSequence $sequence): int
    {
        return DocumentNumberEvent::query()->where('sequence_id', $sequence->id)->count();
    }

    /**
     * Issuance ledger for a sequence plus the gap list (numbers below
     * `next_number` with no `issued` event) — the audit view behind Annex 5.
     *
     * @return array{
     *     events: Collection<int, DocumentNumberEvent>,
     *     issued_count: int,
     *     next_number: int,
     *     gaps: array<int, int>,
     *     gaps_truncated: bool
     * }
     */
    public function ledger(DocumentNumberSequence $sequence, int $eventLimit = 200, int $gapLimit = 200): array
    {
        $events = DocumentNumberEvent::query()
            ->where('sequence_id', $sequence->id)
            ->orderByDesc('number_value')
            ->orderByDesc('id')
            ->limit($eventLimit)
            ->get();

        $issued = DocumentNumberEvent::query()
            ->where('sequence_id', $sequence->id)
            ->where('status', DocumentNumberEvent::STATUS_ISSUED)
            ->pluck('number_value')
            ->map(fn ($value): int => (int) $value)
            ->all();

        $issuedSet = array_flip($issued);
        $gaps = [];
        $truncated = false;
        $max = max(0, (int) $sequence->next_number - 1);

        for ($value = 1; $value <= $max; $value++) {
            if (isset($issuedSet[$value])) {
                continue;
            }

            if (count($gaps) >= $gapLimit) {
                $truncated = true;

                break;
            }

            $gaps[] = $value;
        }

        return [
            'events' => $events,
            'issued_count' => count($issued),
            'next_number' => (int) $sequence->next_number,
            'gaps' => $gaps,
            'gaps_truncated' => $truncated,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<DocumentNumberSequence>
     */
    private function query(array $filters): Builder
    {
        $query = DocumentNumberSequence::query()
            ->with(['numberingType', 'branch', 'terminal', 'fiscalYear']);

        foreach (['branch_id', 'terminal_id', 'fiscal_year_id'] as $column) {
            if (array_key_exists($column, $filters) && $filters[$column] !== null && $filters[$column] !== '') {
                $query->where($column, $filters[$column]);
            }
        }

        if (! empty($filters['numbering_type_key'])) {
            $query->whereHas('numberingType', function (Builder $typeQuery) use ($filters): void {
                $typeQuery->where('key', $filters['numbering_type_key']);
            });
        }

        return $query->orderBy('numbering_type_id')->orderBy('branch_id')->orderBy('terminal_id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveType(array $data): NumberingType
    {
        $key = (string) ($data['numbering_type_key'] ?? '');

        return NumberingType::query()->where('key', $key)->firstOrFail();
    }
}
