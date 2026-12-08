<?php

namespace Ibiz\Modules\Tax\Database\Seeders;

use Ibiz\Modules\Setup\Models\Branch;
use Ibiz\Modules\Tax\Models\LocalTax;
use Illuminate\Database\Seeder;

class LocalTaxSeeder extends Seeder
{
    public function run(): void
    {
        Branch::query()->each(function (Branch $branch) {
            LocalTax::firstOrCreate(
                [
                    'branch_id' => $branch->id,
                    'local_city' => 'Default City',
                ],
                [
                    'default_type' => 'goods',
                    'rate_import_export' => 0,
                    'rate_import_export_schg' => 0,
                    'entry_tax' => 0,
                    'service_tax' => 0,
                    'is_active' => true,
                ]
            );
        });
    }
}
