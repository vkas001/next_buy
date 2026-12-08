<?php

namespace Ibiz\Modules\Inventory\Database\Seeders;

use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemPrice;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Item\PriceList;
use Ibiz\Modules\Inventory\Models\Item\PriceTier;
use Ibiz\Modules\Setup\Models\CompanyUser;
use Illuminate\Database\Seeder;

/**
 * Seeds a retail price row for every item (purchase / sale / MRP / min sale)
 * against its primary unit, the RETAIL tier and the default retail price list.
 */
class ItemPriceSeeder extends Seeder
{
    public function run(): void
    {
        $retailTier = PriceTier::on('company')->where('code', 'RETAIL')->first();
        $priceList = PriceList::on('company')->where('code', 'DEFAULT-RETAIL')->first();

        if ($retailTier === null || $priceList === null) {
            return;
        }

        $createdBy = CompanyUser::on('company')->value('id');
        $today = now()->toDateString();

        foreach (Item::on('company')->get() as $item) {
            $unit = ItemUnit::on('company')
                ->where('item_id', $item->id)
                ->where('is_main', true)
                ->first();

            if ($unit === null) {
                continue;
            }

            ItemPrice::on('company')->updateOrCreate(
                [
                    'item_id' => $item->id,
                    'item_unit_id' => $unit->id,
                    'price_tier_id' => $retailTier->id,
                    'price_list_id' => $priceList->id,
                    'min_quantity' => 1,
                ],
                [
                    'purchase_price' => 10000,
                    'sale_price' => 15000,
                    'mrp' => 16000,
                    'min_sale_price' => 15000,
                    'max_discount_percent' => 0,
                    'max_discount_amount' => 0,
                    'max_quantity' => null,
                    'is_tax_inclusive' => false,
                    'valid_from' => $today,
                    'valid_to' => null,
                    'priority' => 1,
                    'is_active' => true,
                    'created_by_user_id' => $createdBy,
                ],
            );
        }
    }
}
