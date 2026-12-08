<?php

namespace Ibiz\Modules\Masters\Database\Seeders;

use Ibiz\Modules\Masters\Models\TaxCategory;
use Ibiz\Modules\Tax\Models\TaxRateChange;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

/**
 * Seeds the canonical tax categories (and their initial rate change) into the
 * ACTIVE company database.
 *
 * Company DBs are self-contained, so this seeds `TaxCategory::on('company')`
 * directly instead of iterating the legacy multi-company `companies` list
 * (which does not exist in company databases). Names must match what the
 * inventory seeders resolve (`VAT 13%`, `Service VAT`).
 */
class TaxCategorySeeder extends Seeder
{
    /**
     * @var array<int, array{name: string, type: string, rate_local: float, rate_imp_exp: float, service_tax_rate: float, zero_tax_type: string|null, is_default?: bool}>
     */
    public const CATEGORIES = [
        ['name' => 'No Tax', 'type' => 'goods', 'rate_local' => 0, 'rate_imp_exp' => 0, 'service_tax_rate' => 0, 'zero_tax_type' => null, 'is_default' => true],
        ['name' => 'VAT 13%', 'type' => 'goods', 'rate_local' => 13, 'rate_imp_exp' => 0, 'service_tax_rate' => 0, 'zero_tax_type' => null],
        ['name' => 'VAT Exempt', 'type' => 'goods', 'rate_local' => 0, 'rate_imp_exp' => 0, 'service_tax_rate' => 0, 'zero_tax_type' => 'exempt'],
        ['name' => 'VAT Zero Rated', 'type' => 'goods', 'rate_local' => 0, 'rate_imp_exp' => 0, 'service_tax_rate' => 0, 'zero_tax_type' => 'nil-rated'],
        ['name' => 'Non-VAT', 'type' => 'goods', 'rate_local' => 0, 'rate_imp_exp' => 0, 'service_tax_rate' => 0, 'zero_tax_type' => null],
        ['name' => 'Import VAT', 'type' => 'goods', 'rate_local' => 0, 'rate_imp_exp' => 13, 'service_tax_rate' => 0, 'zero_tax_type' => null],
        ['name' => 'Service VAT', 'type' => 'services', 'rate_local' => 0, 'rate_imp_exp' => 0, 'service_tax_rate' => 13, 'zero_tax_type' => null],
        ['name' => 'Excise Applicable', 'type' => 'goods', 'rate_local' => 0, 'rate_imp_exp' => 0, 'service_tax_rate' => 0, 'zero_tax_type' => null],
    ];

    public function run(): void
    {
        if (! Schema::hasTable('tax_categories')) {
            return;
        }

        $effectiveDate = now()->toDateString();
        $hasRateChanges = Schema::hasTable('tax_rate_changes');

        foreach (self::CATEGORIES as $row) {
            $category = TaxCategory::on('company')->updateOrCreate(
                ['name' => $row['name']],
                [
                    'type' => $row['type'],
                    'rate_local' => $row['rate_local'],
                    'rate_imp_exp' => $row['rate_imp_exp'],
                    'service_tax_rate' => $row['service_tax_rate'],
                    'zero_tax_type' => $row['zero_tax_type'],
                    'tax_on_mrp_type' => 'exclusive',
                    'is_active' => true,
                    'is_default' => $row['is_default'] ?? false,
                ],
            );

            if (! $hasRateChanges) {
                continue;
            }

            TaxRateChange::on('company')->updateOrCreate(
                ['tax_category_id' => $category->id, 'effective_date' => $effectiveDate],
                [
                    'effective_from' => $effectiveDate,
                    'rate_local' => $row['rate_local'],
                    'rate_imp_exp' => $row['rate_imp_exp'],
                    'service_tax_rate' => $row['service_tax_rate'],
                    'zero_tax_type' => $row['zero_tax_type'],
                    'tax_on_mrp_type' => 'exclusive',
                    'is_active' => true,
                ],
            );
        }
    }
}
