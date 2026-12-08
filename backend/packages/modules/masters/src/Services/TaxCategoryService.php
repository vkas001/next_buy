<?php

namespace Ibiz\Modules\Masters\Services;

use Ibiz\Modules\Masters\Models\TaxCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Validation + protection rules for tax categories.
 *
 * Kept out of the controller so the rules can be reused by seeders/importers
 * and the HTTP surface stays a thin declaration.
 */
class TaxCategoryService
{
    /**
     * @return array<string, mixed>
     */
    public function rules(?int $id = null): array
    {
        return [
            'name' => [
                'required', 'string', 'max:255',
                Rule::unique(TaxCategory::class, 'name')->ignore($id),
            ],
            'type' => 'required|in:goods,services',
            'rate_local' => 'nullable|numeric|min:0|max:100',
            'rate_imp_exp' => 'nullable|numeric|min:0|max:100',
            'zero_tax_type' => 'nullable|string|max:50',
            'tax_on_mrp' => 'boolean',
            'mrp_tax_rate' => 'nullable|numeric|min:0|max:100',
            'tax_on_mrp_type' => 'nullable|string|max:50',
            'service_tax_rate' => 'nullable|numeric|min:0|max:100',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    public function isProtected(Model $row): bool
    {
        return false;
    }
}
