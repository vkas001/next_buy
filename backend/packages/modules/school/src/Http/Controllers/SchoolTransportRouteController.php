<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\School\Http\Resources\SchoolTransportRouteResource;
use Ibiz\Modules\School\Models\SchoolTransportRoute;
use Illuminate\Validation\Rule;

class SchoolTransportRouteController extends ModuleCrudController
{
    protected string $model = SchoolTransportRoute::class;

    protected string $resource = SchoolTransportRouteResource::class;

    protected string $label = 'Transport route';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'code'];

    /** @var array<int, string> */
    protected array $orderBy = ['name'];

    protected bool $supportsActiveFilter = true;

    /** @var array<int, string> */
    protected array $with = ['stops'];

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:60', Rule::unique(SchoolTransportRoute::class, 'code')->ignore($id)],
            'fee_minor' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ];
    }
}
