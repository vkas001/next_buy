<?php

namespace Ibiz\Modules\Masters\Services;

use Ibiz\Modules\Masters\Models\DocumentTemplate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Document template CRUD for the masters module.
 *
 * Thin seam over DocumentTemplate so the controller only validates, delegates
 * and serializes. Template *setup* (defaults, linking to document types) stays
 * in DocumentTemplateSetupService.
 */
class DocumentTemplateService
{
    /**
     * @param  array<string, mixed>  $filters  search, is_default and per-page options
     */
    public function listing(array $filters = []): LengthAwarePaginator
    {
        $query = DocumentTemplate::query()->with([
            'salesDocumentTypes',
            'voucherTypes',
            'purchaseTypes',
            'terminals',
        ]);

        if (($filters['search'] ?? null) !== null && $filters['search'] !== '') {
            $search = (string) $filters['search'];
            $query->where(function (Builder $q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if (array_key_exists('is_default', $filters) && $filters['is_default'] !== null) {
            $query->where('is_default', (bool) $filters['is_default']);
        }

        $perPage = min(200, max(1, (int) ($filters['per_page'] ?? 20)));

        return $query->orderByDesc('is_default')->orderBy('name')->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): DocumentTemplate
    {
        return DocumentTemplate::create($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(DocumentTemplate $template, array $data): DocumentTemplate
    {
        $template->update($data);

        return $template->refresh();
    }

    public function delete(DocumentTemplate $template): void
    {
        $template->delete();
    }
}
