<?php

declare(strict_types=1);

namespace Ibiz\Modules\GamingZone\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\GamingZone\Http\Resources\GzStationResource;
use Ibiz\Modules\GamingZone\Models\GzStation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GzStationController extends ModuleCrudController
{
    protected string $model = GzStation::class;

    protected string $resource = GzStationResource::class;

    protected string $label = 'Station';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'code'];

    /** @var array<int, string> */
    protected array $orderBy = ['name'];

    protected bool $supportsActiveFilter = true;

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('station_type')) {
            $query->where('station_type', (string) $request->input('station_type'));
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
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:60', Rule::unique(GzStation::class, 'code')->ignore($id)],
            'station_type' => ['required', Rule::in(GzStation::TYPES)],
            'hourly_rate_minor' => ['required', 'integer', 'min:0'],
            'status' => ['nullable', Rule::in(GzStation::STATUSES)],
            'is_active' => ['boolean'],
        ];
    }
}
