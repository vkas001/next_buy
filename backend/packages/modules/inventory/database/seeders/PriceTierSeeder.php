<?php

namespace Ibiz\Modules\Inventory\Database\Seeders;

use Ibiz\Modules\Inventory\Models\Item\PriceTier;
use Illuminate\Database\Seeder;

class PriceTierSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $tiers = [
            ['name' => 'Retail', 'code' => 'RETAIL', 'priority' => 1],
            ['name' => 'Wholesale', 'code' => 'WHOLESALE', 'priority' => 2],
            ['name' => 'Bulk', 'code' => 'BULK', 'priority' => 3],
            ['name' => 'Distributor', 'code' => 'DIST', 'priority' => 4],
            ['name' => 'VIP', 'code' => 'VIP', 'priority' => 5],
        ];

        foreach ($tiers as $tier) {
            PriceTier::on('company')->updateOrCreate(
                ['code' => $tier['code']],
                $tier,
            );
        }
    }
}
