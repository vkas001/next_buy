<?php

declare(strict_types=1);

namespace Ibiz\Modules\Resources\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Resources\Http\Resources\ResourceTypeResource;
use Ibiz\Modules\Resources\Models\ResourceType;
use Illuminate\Validation\Rule;

class ResourceTypeController extends ModuleCrudController
{
    protected string $model = ResourceType::class;

    protected string $resource = ResourceTypeResource::class;

    protected string $label = 'Resource type';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'code'];

    /** @var array<int, string> */
    protected array $orderBy = ['name'];

    protected bool $supportsActiveFilter = true;

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'code' => ['required', 'string', 'max:60', Rule::unique(ResourceType::class, 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ];
    }
}
