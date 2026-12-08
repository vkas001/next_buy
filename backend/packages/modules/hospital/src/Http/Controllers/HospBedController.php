<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospital\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Hospital\Http\Resources\HospBedResource;
use Ibiz\Modules\Hospital\Models\HospBed;
use Ibiz\Modules\Hospital\Models\HospWard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class HospBedController extends ModuleCrudController
{
    protected string $model = HospBed::class;

    protected string $resource = HospBedResource::class;

    protected string $label = 'Bed';

    /** @var array<int, string> */
    protected array $searchable = ['number', 'category'];

    /** @var array<int, string> */
    protected array $orderBy = ['number'];

    protected bool $supportsActiveFilter = true;

    /** @var array<int, string> */
    protected array $with = ['ward'];

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('ward_id')) {
            $query->where('ward_id', (int) $request->input('ward_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'ward_id' => ['required', 'integer', Rule::exists(HospWard::class, 'id')],
            'number' => [
                'required', 'string', 'max:40',
                Rule::unique(HospBed::class, 'number')
                    ->where(fn ($q) => $q->where('ward_id', (int) request()->input('ward_id')))
                    ->ignore($id),
            ],
            'category' => ['nullable', 'string', 'max:60'],
            'daily_rate_minor' => ['integer', 'min:0'],
            'status' => ['nullable', Rule::in(HospBed::STATUSES)],
            'is_active' => ['boolean'],
        ];
    }
}
