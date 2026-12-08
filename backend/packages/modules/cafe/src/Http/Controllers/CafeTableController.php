<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Cafe\Http\Resources\CafeTableResource;
use Ibiz\Modules\Cafe\Models\CafeTable;
use Illuminate\Validation\Rule;

class CafeTableController extends ModuleCrudController
{
    protected string $model = CafeTable::class;

    protected string $resource = CafeTableResource::class;

    protected string $label = 'Cafe table';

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
            'code' => ['required', 'string', 'max:60', Rule::unique(CafeTable::class, 'code')->ignore($id)],
            'area' => ['nullable', 'string', 'max:120'],
            'seats' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'status' => ['nullable', Rule::in(CafeTable::STATUSES)],
            'is_active' => ['boolean'],
        ];
    }
}
