<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\School\Http\Resources\SchoolClassResource;
use Ibiz\Modules\School\Models\SchoolClass;
use Illuminate\Validation\Rule;

class SchoolClassController extends ModuleCrudController
{
    protected string $model = SchoolClass::class;

    protected string $resource = SchoolClassResource::class;

    protected string $label = 'Class';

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
            'code' => ['required', 'string', 'max:60', Rule::unique(SchoolClass::class, 'code')->ignore($id)],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ];
    }
}
