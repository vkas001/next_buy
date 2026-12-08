<?php

declare(strict_types=1);

namespace Ibiz\Modules\Recruitment\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Recruitment\Http\Resources\PostingResource;
use Ibiz\Modules\Recruitment\Models\RecJobPosting;
use Ibiz\Modules\Recruitment\Models\RecJobRequisition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PostingController extends ModuleCrudController
{
    protected string $model = RecJobPosting::class;

    protected string $resource = PostingResource::class;

    protected string $label = 'Job posting';

    /** @var array<int, string> */
    protected array $searchable = ['title'];

    /** @var array<int, string> */
    protected array $orderBy = ['title'];

    protected bool $supportsActiveFilter = true;

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('requisition_id')) {
            $query->where('requisition_id', (int) $request->input('requisition_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('channel')) {
            $query->where('channel', (string) $request->input('channel'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'requisition_id' => ['required', 'integer', Rule::exists(RecJobRequisition::class, 'id')],
            'title' => ['required', 'string', 'max:255'],
            'channel' => ['nullable', Rule::in(RecJobPosting::CHANNELS)],
            'external_url' => ['nullable', 'url', 'max:500'],
            'status' => ['nullable', Rule::in(RecJobPosting::STATUSES)],
            'published_at' => ['nullable', 'date'],
            'closed_at' => ['nullable', 'date'],
            'is_active' => ['boolean'],
        ];
    }
}
