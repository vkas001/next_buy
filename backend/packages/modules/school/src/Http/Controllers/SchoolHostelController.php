<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\School\Http\Resources\SchoolHostelResource;
use Ibiz\Modules\School\Models\SchoolHostel;
use Illuminate\Validation\Rule;

class SchoolHostelController extends ModuleCrudController
{
    protected string $model = SchoolHostel::class;

    protected string $resource = SchoolHostelResource::class;

    protected string $label = 'Hostel';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'code'];

    /** @var array<int, string> */
    protected array $orderBy = ['name'];

    protected bool $supportsActiveFilter = true;

    /** @var array<int, string> */
    protected array $with = ['rooms'];

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:60', Rule::unique(SchoolHostel::class, 'code')->ignore($id)],
            'type' => ['nullable', 'string', 'max:40'],
            'is_active' => ['boolean'],
        ];
    }
}
