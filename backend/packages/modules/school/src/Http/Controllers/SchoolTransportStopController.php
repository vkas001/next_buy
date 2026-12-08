<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\School\Http\Resources\SchoolTransportStopResource;
use Ibiz\Modules\School\Models\SchoolTransportRoute;
use Ibiz\Modules\School\Models\SchoolTransportStop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SchoolTransportStopController extends ModuleCrudController
{
    protected string $model = SchoolTransportStop::class;

    protected string $resource = SchoolTransportStopResource::class;

    protected string $label = 'Transport stop';

    /** @var array<int, string> */
    protected array $searchable = ['name'];

    /** @var array<int, string> */
    protected array $orderBy = ['route_id', 'sequence'];

    protected bool $supportsActiveFilter = false;

    /** @var array<int, string> */
    protected array $with = ['route'];

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'route_id' => ['required', 'integer', Rule::exists(SchoolTransportRoute::class, 'id')],
            'name' => ['required', 'string', 'max:255'],
            'sequence' => ['required', 'integer', 'min:1'],
            'pickup_time' => ['nullable', 'date_format:H:i'],
            'drop_time' => ['nullable', 'date_format:H:i'],
        ];
    }

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('route_id')) {
            $query->where('route_id', (int) $request->input('route_id'));
        }
    }
}
