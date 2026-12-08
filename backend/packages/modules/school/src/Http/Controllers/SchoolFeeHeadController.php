<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\School\Http\Resources\SchoolFeeHeadResource;
use Ibiz\Modules\School\Models\SchoolFeeHead;
use Illuminate\Validation\Rule;

class SchoolFeeHeadController extends ModuleCrudController
{
    protected string $model = SchoolFeeHead::class;

    protected string $resource = SchoolFeeHeadResource::class;

    protected string $label = 'Fee head';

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
            'code' => ['required', 'string', 'max:60', Rule::unique(SchoolFeeHead::class, 'code')->ignore($id)],
            'is_active' => ['boolean'],
        ];
    }
}
