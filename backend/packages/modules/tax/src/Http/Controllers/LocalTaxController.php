<?php

declare(strict_types=1);

namespace Ibiz\Modules\Tax\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Setup\Models\Branch;
use Ibiz\Modules\Tax\Http\Resources\LocalTaxResource;
use Ibiz\Modules\Tax\Models\LocalTax;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Company-tier local (municipal) tax register.
 *
 * `local_city` is unique per branch — the scoped unique rule mirrors the
 * `local_taxes(branch_id, local_city)` database constraint. Model-based rule
 * objects are required here because `local_taxes` lives in the company DB.
 */
class LocalTaxController extends ModuleCrudController
{
    protected string $model = LocalTax::class;

    protected string $resource = LocalTaxResource::class;

    protected string $label = 'Local tax';

    /** @var array<int, string> */
    protected array $searchable = ['local_city'];

    protected array $orderBy = ['local_city'];

    protected bool $supportsActiveFilter = true;

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('branch_id')) {
            $query->where('branch_id', (int) $request->input('branch_id'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        $branchId = request()->input('branch_id');

        return [
            'branch_id' => ['required', 'integer', Rule::exists(Branch::class, 'id')],
            'local_city' => [
                'required', 'string', 'max:255',
                Rule::unique(LocalTax::class, 'local_city')
                    ->ignore($id)
                    ->where('branch_id', $branchId),
            ],
            'default_type' => ['nullable', Rule::in(['goods', 'services'])],
            'rate_import_export' => 'nullable|numeric',
            'rate_import_export_schg' => 'nullable|numeric',
            'entry_tax' => 'nullable|numeric',
            'service_tax' => 'nullable|numeric',
            'is_active' => 'boolean',
        ];
    }
}
