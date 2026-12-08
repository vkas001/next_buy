<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospital\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Hospital\Http\Resources\HospVisitTypeResource;
use Ibiz\Modules\Hospital\Models\HospVisitType;
use Illuminate\Validation\Rule;

class HospVisitTypeController extends ModuleCrudController
{
    protected string $model = HospVisitType::class;

    protected string $resource = HospVisitTypeResource::class;

    protected string $label = 'Visit type';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'slug'];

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
            'slug' => ['required', 'string', 'max:60', Rule::unique(HospVisitType::class, 'slug')->ignore($id)],
            'fee_minor' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ];
    }
}
