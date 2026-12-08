<?php

declare(strict_types=1);

namespace Ibiz\Modules\Kds\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Kds\Http\Resources\KdsStationResource;
use Ibiz\Modules\Kds\Models\KdsStation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class KdsStationController extends ModuleCrudController
{
    protected string $model = KdsStation::class;

    protected string $resource = KdsStationResource::class;

    protected string $label = 'Station';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'code'];

    /** @var array<int, string> */
    protected array $orderBy = ['sort_order', 'name'];

    protected bool $supportsActiveFilter = true;

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('station_type')) {
            $query->where('station_type', (string) $request->input('station_type'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:60', Rule::unique(KdsStation::class, 'code')->ignore($id)],
            'station_type' => ['required', Rule::in(KdsStation::TYPES)],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ];
    }
}
