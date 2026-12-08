<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospital\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Hospital\Http\Resources\HospLabTestResource;
use Ibiz\Modules\Hospital\Models\HospLabTest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class HospLabTestController extends ModuleCrudController
{
    protected string $model = HospLabTest::class;

    protected string $resource = HospLabTestResource::class;

    protected string $label = 'Lab test';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'code', 'category', 'specimen'];

    /** @var array<int, string> */
    protected array $orderBy = ['name'];

    protected bool $supportsActiveFilter = true;

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('category')) {
            $query->where('category', (string) $request->input('category'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:60', Rule::unique(HospLabTest::class, 'code')->ignore($id)],
            'category' => ['nullable', 'string', 'max:80'],
            'specimen' => ['nullable', 'string', 'max:80'],
            'unit' => ['nullable', 'string', 'max:40'],
            'reference_range' => ['nullable', 'string', 'max:255'],
            'price_minor' => ['integer', 'min:0'],
            'is_active' => ['boolean'],
        ];
    }
}
