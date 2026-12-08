<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospital\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Hospital\Http\Resources\HospDepartmentResource;
use Ibiz\Modules\Hospital\Models\HospDepartment;
use Illuminate\Validation\Rule;

class HospDepartmentController extends ModuleCrudController
{
    protected string $model = HospDepartment::class;

    protected string $resource = HospDepartmentResource::class;

    protected string $label = 'Department';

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
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:60', Rule::unique(HospDepartment::class, 'code')->ignore($id)],
            'parent_id' => ['nullable', 'integer', Rule::exists(HospDepartment::class, 'id')],
            'is_active' => ['boolean'],
        ];
    }
}
