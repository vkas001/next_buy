<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospital\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Hospital\Http\Resources\HospWardResource;
use Ibiz\Modules\Hospital\Models\HospWard;
use Illuminate\Validation\Rule;

class HospWardController extends ModuleCrudController
{
    protected string $model = HospWard::class;

    protected string $resource = HospWardResource::class;

    protected string $label = 'Ward';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'code', 'floor'];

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
            'code' => ['required', 'string', 'max:60', Rule::unique(HospWard::class, 'code')->ignore($id)],
            'floor' => ['nullable', 'string', 'max:40'],
            'is_active' => ['boolean'],
        ];
    }
}
