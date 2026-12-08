<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospital\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Hospital\Http\Resources\HospPractitionerResource;
use Ibiz\Modules\Hospital\Models\HospPractitioner;
use Illuminate\Validation\Rule;

class HospPractitionerController extends ModuleCrudController
{
    protected string $model = HospPractitioner::class;

    protected string $resource = HospPractitionerResource::class;

    protected string $label = 'Practitioner';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'specialty', 'nmc_no'];

    /** @var array<int, string> */
    protected array $orderBy = ['name'];

    protected bool $supportsActiveFilter = true;

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'employee_id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:255'],
            'specialty' => ['nullable', 'string', 'max:255'],
            'qualification' => ['nullable', 'string', 'max:255'],
            'nmc_no' => ['nullable', 'string', 'max:60', Rule::unique(HospPractitioner::class, 'nmc_no')->ignore($id)],
            'is_active' => ['boolean'],
        ];
    }
}
