<?php

declare(strict_types=1);

namespace Ibiz\Modules\Pharmacy\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Pharmacy\Http\Resources\PharmDrugResource;
use Ibiz\Modules\Pharmacy\Models\PharmDrug;
use Illuminate\Validation\Rule;

class PharmDrugController extends ModuleCrudController
{
    protected string $model = PharmDrug::class;

    protected string $resource = PharmDrugResource::class;

    protected string $label = 'Drug';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'code', 'generic_name'];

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
            'code' => ['required', 'string', 'max:60', Rule::unique(PharmDrug::class, 'code')->ignore($id)],
            'generic_name' => ['nullable', 'string', 'max:255'],
            'form' => ['nullable', 'string', 'max:80'],
            'strength' => ['nullable', 'string', 'max:80'],
            'is_controlled' => ['boolean'],
            'tax_category_id' => ['nullable', 'integer'],
            'is_active' => ['boolean'],
        ];
    }
}
