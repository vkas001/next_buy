<?php

declare(strict_types=1);

namespace Ibiz\Modules\Logistics\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Logistics\Http\Resources\LogCarrierResource;
use Ibiz\Modules\Logistics\Models\LogCarrier;
use Illuminate\Validation\Rule;

class LogCarrierController extends ModuleCrudController
{
    protected string $model = LogCarrier::class;

    protected string $resource = LogCarrierResource::class;

    protected string $label = 'Carrier';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'code', 'contact'];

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
            'code' => ['required', 'string', 'max:60', Rule::unique(LogCarrier::class, 'code')->ignore($id)],
            'contact' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ];
    }
}
