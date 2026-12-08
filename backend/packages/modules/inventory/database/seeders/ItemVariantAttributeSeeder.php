<?php

namespace Ibiz\Modules\Inventory\Database\Seeders;

use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemVariantAttribute;
use Ibiz\Modules\Inventory\Models\Item\VariantAttribute;
use Illuminate\Database\Seeder;

/**
 * Associates the variant attributes (Size, Color, RAM, Storage, …) that each
 * seeded variant parent item varies by.
 */
class ItemVariantAttributeSeeder extends Seeder
{
    /**
     * @var array<string, array<int, string>>
     */
    public const ATTRIBUTES_BY_ITEM = [
        'TSHIRT-COTTON' => ['size', 'color'],
        'LAPTOP-PRO' => ['ram', 'storage'],
    ];

    public function run(): void
    {
        foreach (self::ATTRIBUTES_BY_ITEM as $code => $slugs) {
            $item = Item::on('company')->where('code', $code)->first();

            if ($item === null) {
                continue;
            }

            $order = 0;

            foreach ($slugs as $slug) {
                $attribute = VariantAttribute::on('company')->where('slug', $slug)->first();

                if ($attribute === null) {
                    continue;
                }

                ItemVariantAttribute::on('company')->updateOrCreate(
                    ['item_id' => $item->id, 'variant_attribute_id' => $attribute->id],
                    ['is_visible' => true, 'sort_order' => $order++],
                );
            }
        }
    }
}
