<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Cafe\Http\Resources\CafeStationResource;
use Ibiz\Modules\Cafe\Models\CafeStation;
use Illuminate\Validation\Rule;

class CafeStationController extends ModuleCrudController
{
    protected string $model = CafeStation::class;

    protected string $resource = CafeStationResource::class;

    protected string $label = 'Cafe station';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'code'];

    /** @var array<int, string> */
    protected array $orderBy = ['sort_order', 'name'];

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:60', Rule::unique(CafeStation::class, 'code')->ignore($id)],
            'type' => ['nullable', Rule::in(CafeStation::TYPES)],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ];
    }
}
