<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\CompanyType;
use Illuminate\Database\Seeder;

/**
 * Seeds the **central canonical** company-type catalog from the shared
 * category list ({@see CompanyCategorySeeder::CATEGORIES}). Tenant
 * `company_categories` remain the effective per-tenant (override) catalog.
 */
class CompanyTypeSeeder extends Seeder
{
    public function run(): void
    {
        $sort = 0;

        foreach (CompanyCategorySeeder::CATEGORIES as $key => $category) {
            CompanyType::updateOrCreate(
                ['key' => $key],
                [
                    'display_name' => $category['display_name'],
                    'description' => $category['description'],
                    'vocabulary' => $category['vocabulary'],
                    'is_active' => true,
                    'sort_order' => $sort += 10,
                ],
            );
        }
    }
}
