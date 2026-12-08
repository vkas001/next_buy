<?php

namespace Ibiz\Modules\Tax\Database\Seeders;

use App\Models\Company;
use Ibiz\Modules\Tax\Models\TdsCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

class TdsCategorySeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('tds_categories') || ! Schema::hasTable('companies')) {
            return;
        }

        $rows = [
            ['name' => 'Professional Service TDS', 'code' => 'TDS-PROF', 'section' => 'Service', 'rate' => 1.50],
            ['name' => 'Rent Payment TDS', 'code' => 'TDS-RENT', 'section' => 'Rent', 'rate' => 10.00],
            ['name' => 'Contract Payment TDS', 'code' => 'TDS-CONTRACT', 'section' => 'Contract', 'rate' => 1.00],
        ];

        Company::query()->each(function (Company $company) use ($rows): void {
            foreach ($rows as $row) {
                TdsCategory::query()->updateOrCreate(
                    ['company_id' => $company->id, 'name' => $row['name']],
                    [
                        'code' => $row['code'],
                        'section' => $row['section'],
                        'rate' => $row['rate'],
                        'applies_to' => 'payment',
                        'account_id' => null,
                        'payable_account_id' => null,
                        'is_active' => true,
                        'description' => 'Configurable placeholder TDS category.',
                    ]
                );
            }
        });
    }
}
