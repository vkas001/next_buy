<?php

namespace Ibiz\Modules\Inventory\Database\Seeders;

use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemVariantAttributeValue;
use Ibiz\Modules\Inventory\Models\Item\VariantAttributeValue;
use Illuminate\Database\Seeder;

/**
 * Associates the allowed variant attribute values for each seeded variant
 * parent item (the values a shopper can pick).
 */
class ItemVariantAttributeValueSeeder extends Seeder
{
    /**
     * @var array<string, array<int, string>>
     */
    public const VALUES_BY_ITEM = [
        'TSHIRT-COTTON' => ['S', 'M', 'L', 'Black', 'White'],
        'LAPTOP-PRO' => ['8 GB', '16 GB', '256 GB', '512 GB'],
    ];

    public function run(): void
    {
        foreach (self::VALUES_BY_ITEM as $code => $labels) {
            $item = Item::on('company')->where('code', $code)->first();

            if ($item === null) {
                continue;
            }

            $order = 0;

            foreach ($labels as $label) {
                $values = VariantAttributeValue::on('company')->where('value', $label)->get();

                foreach ($values as $value) {
                    ItemVariantAttributeValue::on('company')->updateOrCreate(
                        ['item_id' => $item->id, 'variant_attribute_value_id' => $value->id],
                        ['is_active' => true, 'sort_order' => $order++],
                    );
                }
            }
        }
    }
}
