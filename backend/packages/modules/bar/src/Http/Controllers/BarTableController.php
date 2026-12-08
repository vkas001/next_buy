<?php

declare(strict_types=1);

namespace Ibiz\Modules\Bar\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Bar\Http\Resources\BarTableResource;
use Ibiz\Modules\Bar\Models\BarTable;
use Illuminate\Validation\Rule;

class BarTableController extends ModuleCrudController
{
    protected string $model = BarTable::class;

    protected string $resource = BarTableResource::class;

    protected string $label = 'Bar table';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'code', 'area'];

    /** @var array<int, string> */
    protected array $orderBy = ['name'];

    protected bool $supportsActiveFilter = true;

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:60', Rule::unique(BarTable::class, 'code')->ignore($id)],
            'area' => ['nullable', 'string', 'max:120'],
            'seats' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'status' => ['nullable', Rule::in(BarTable::STATUSES)],
            'is_active' => ['boolean'],
        ];
    }
}
