<?php

declare(strict_types=1);

namespace Ibiz\Modules\Tax\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Masters\Models\TaxCategory;
use Ibiz\Modules\Tax\Http\Resources\TaxRateChangeResource;
use Ibiz\Modules\Tax\Models\TaxRateChange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Company-tier tax rate-change register.
 *
 * PermissionRegistry grants `tax_rate_change` create/view only — rate changes
 * are an append-only history — so this controller exposes index/show/store and
 * no update/destroy (the routes file mirrors that).
 */
class TaxRateChangeController extends ModuleCrudController
{
    protected string $model = TaxRateChange::class;

    protected string $resource = TaxRateChangeResource::class;

    protected string $label = 'Tax rate change';

    /** tax_rate_changes has no `name` column — only zero_tax_type is free text. */
    protected array $searchable = ['zero_tax_type'];

    protected array $orderBy = ['effective_date'];

    protected bool $supportsActiveFilter = true;

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('tax_category_id')) {
            $query->where('tax_category_id', (int) $request->input('tax_category_id'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'tax_category_id' => ['required', 'integer', Rule::exists(TaxCategory::class, 'id')],
            // Mirrors the DB composite unique (tax_category_id, effective_date).
            'effective_date' => [
                'required',
                'date',
                Rule::unique(TaxRateChange::class, 'effective_date')
                    ->where('tax_category_id', request()->input('tax_category_id'))
                    ->ignore($id),
            ],
            'effective_from' => 'nullable|date',
            'rate_local' => 'nullable|numeric|min:0|max:100',
            'rate_imp_exp' => 'nullable|numeric|min:0|max:100',
            'rate_local_surcharge' => 'nullable|numeric|min:0|max:100',
            'rate_imp_exp_surcharge' => 'nullable|numeric|min:0|max:100',
            'entry_tax_rate' => 'nullable|numeric|min:0|max:100',
            'service_tax_rate' => 'nullable|numeric|min:0|max:100',
            'mrp_tax_rate' => 'nullable|numeric|min:0|max:100',
            'zero_tax_type' => ['nullable', Rule::in(['exempt', 'nil-rated', 'tax-paid'])],
            'tax_on_mrp' => 'boolean',
            'tax_on_mrp_type' => ['nullable', Rule::in(['inclusive', 'exclusive'])],
            'is_active' => 'boolean',
        ];
    }
}
