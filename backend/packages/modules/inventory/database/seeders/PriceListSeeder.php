<?php

namespace Ibiz\Modules\Inventory\Database\Seeders;

use Ibiz\Modules\Inventory\Models\Item\PriceList;
use Ibiz\Modules\Inventory\Models\Item\PriceTier;
use Illuminate\Database\Seeder;

/**
 * Seeds the default retail price list under the RETAIL price tier.
 */
class PriceListSeeder extends Seeder
{
    public function run(): void
    {
        $retailTier = PriceTier::on('company')->where('code', 'RETAIL')->first();

        if ($retailTier === null) {
            return;
        }

        PriceList::on('company')->updateOrCreate(
            ['price_tier_id' => $retailTier->id, 'code' => 'DEFAULT-RETAIL'],
            [
                'name' => 'Default Retail',
                'is_default' => true,
                'is_active' => true,
            ],
        );
    }
}
