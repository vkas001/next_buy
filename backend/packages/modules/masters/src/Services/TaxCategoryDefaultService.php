<?php

namespace Ibiz\Modules\Masters\Services;

use App\Models\Company;
use Ibiz\Modules\Masters\Models\TaxCategory;

class TaxCategoryDefaultService
{
    protected function defaultCategories(): array
    {
        return [
            [
                'name' => 'No Tax',
                'type' => 'goods',
                'rate_local' => 0,
                'rate_imp_exp' => 0,
                'service_tax_rate' => 0,
                'zero_tax_type' => null,
            ],
            [
                'name' => 'Tax 13%',
                'type' => 'goods',
                'rate_local' => 13,
                'rate_imp_exp' => 0,
                'service_tax_rate' => 0,
                'zero_tax_type' => null,
            ],
            [
                'name' => 'Exempt',
                'type' => 'goods',
                'rate_local' => 0,
                'rate_imp_exp' => 0,
                'service_tax_rate' => 0,
                'zero_tax_type' => 'exempt',
            ],
            [
                'name' => 'Nil Rated',
                'type' => 'goods',
                'rate_local' => 0,
                'rate_imp_exp' => 0,
                'service_tax_rate' => 0,
                'zero_tax_type' => 'nil-rated',
            ],
            [
                'name' => 'Tax Paid',
                'type' => 'goods',
                'rate_local' => 0,
                'rate_imp_exp' => 0,
                'service_tax_rate' => 0,
                'zero_tax_type' => 'tax-paid',
            ],
            [
                'name' => 'Import/Export Tax',
                'type' => 'goods',
                'rate_local' => 0,
                'rate_imp_exp' => 13,
                'service_tax_rate' => 0,
                'zero_tax_type' => null,
            ],
            [
                'name' => 'Service Tax',
                'type' => 'services',
                'rate_local' => 0,
                'rate_imp_exp' => 0,
                'service_tax_rate' => 13,
                'zero_tax_type' => null,
            ],
        ];
    }

    /**
     * Ensure the default tax categories exist in the ACTIVE company database.
     * The $company argument is an explicit target-context marker only: the
     * category rows carry no company_id (company DBs are isolated by
     * database), so seeding works both from a create-flow (company given)
     * and from company provisioning (no companies table in the company DB).
     */
    public function ensureForCompany(?Company $company = null): int
    {
        $affected = 0;

        foreach ($this->defaultCategories() as $category) {
            TaxCategory::withoutGlobalScope('tenant_filter')->updateOrCreate(
                [
                    'name' => $category['name'],
                ],
                array_merge(
                    $category,
                    [
                        'tax_on_mrp' => false,
                        'mrp_tax_rate' => 0,
                        'tax_on_mrp_type' => 'exclusive',
                        'is_active' => true,
                        'is_default' => false,
                    ]
                )
            );

            $affected++;
        }

        return $affected;
    }
}
