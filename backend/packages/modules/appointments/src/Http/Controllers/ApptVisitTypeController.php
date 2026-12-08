<?php

declare(strict_types=1);

namespace Ibiz\Modules\Appointments\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Appointments\Http\Resources\ApptVisitTypeResource;
use Ibiz\Modules\Appointments\Models\ApptVisitType;
use Illuminate\Validation\Rule;

class ApptVisitTypeController extends ModuleCrudController
{
    protected string $model = ApptVisitType::class;

    protected string $resource = ApptVisitTypeResource::class;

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
            'slug' => ['required', 'string', 'max:60', Rule::unique(ApptVisitType::class, 'slug')->ignore($id)],
            'duration_minutes' => ['nullable', 'integer', 'min:1'],
            'color' => ['nullable', 'string', 'max:30'],
            'is_active' => ['boolean'],
        ];
    }
}
