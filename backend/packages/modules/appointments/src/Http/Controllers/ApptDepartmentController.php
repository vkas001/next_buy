<?php

declare(strict_types=1);

namespace Ibiz\Modules\Appointments\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Appointments\Http\Resources\ApptDepartmentResource;
use Ibiz\Modules\Appointments\Models\ApptDepartment;
use Illuminate\Validation\Rule;

class ApptDepartmentController extends ModuleCrudController
{
    protected string $model = ApptDepartment::class;

    protected string $resource = ApptDepartmentResource::class;

    protected string $label = 'Department';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'code'];

    /** @var array<int, string> */
    protected array $orderBy = ['sort_order', 'name'];

    protected bool $supportsActiveFilter = true;

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:60', Rule::unique(ApptDepartment::class, 'code')->ignore($id)],
            'parent_id' => ['nullable', 'integer', Rule::exists(ApptDepartment::class, 'id')],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ];
    }
}
