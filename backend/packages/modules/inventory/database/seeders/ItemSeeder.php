<?php

namespace Ibiz\Modules\Inventory\Database\Seeders;

use Ibiz\Modules\Inventory\Models\Brand;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemGroup;
use Ibiz\Modules\Inventory\Models\Item\ItemType;
use Ibiz\Modules\Masters\Models\TaxCategory;
use Illuminate\Database\Seeder;

/**
 * Seeds the demo item catalogue (~20 items) into the ACTIVE company database,
 * linking each item to its item type, brand, group and default tax category.
 *
 * Idempotent: rows are keyed by `code` via a bulk upsert.
 */
class ItemSeeder extends Seeder
{
    /**
     * @var array<int, array{code: string, name: string, sku_prefix: string, reorder_level: int, brand: string, group: string}>
     */
    public const ITEMS = [
        ['code' => 'RICE-BASMATI-5KG', 'name' => 'Basmati Rice 5kg', 'sku_prefix' => 'RICE-BAS', 'reorder_level' => 10, 'brand' => 'HIMALAYAN', 'group' => 'GOODS_FOOD'],
        ['code' => 'RICE-SONA-25KG', 'name' => 'Sona Mansuli Rice 25kg', 'sku_prefix' => 'RICE-SON', 'reorder_level' => 5, 'brand' => 'HIMALAYAN', 'group' => 'GOODS_FOOD'],
        ['code' => 'FLOUR-WHEAT-10KG', 'name' => 'Wheat Flour 10kg', 'sku_prefix' => 'FLOUR', 'reorder_level' => 8, 'brand' => 'GENERIC', 'group' => 'GOODS_FOOD'],
        ['code' => 'OIL-SUNFLOWER-1L', 'name' => 'Sunflower Oil 1L', 'sku_prefix' => 'OIL-SUN', 'reorder_level' => 12, 'brand' => 'GENERIC', 'group' => 'GOODS_FOOD'],
        ['code' => 'OIL-MUSTARD-1L', 'name' => 'Mustard Oil 1L', 'sku_prefix' => 'OIL-MUS', 'reorder_level' => 12, 'brand' => 'GENERIC', 'group' => 'GOODS_FOOD'],
        ['code' => 'SUGAR-1KG', 'name' => 'Sugar 1kg', 'sku_prefix' => 'SUGAR', 'reorder_level' => 20, 'brand' => 'GENERIC', 'group' => 'GOODS_FOOD'],
        ['code' => 'SALT-IODIZED-1KG', 'name' => 'Iodized Salt 1kg', 'sku_prefix' => 'SALT', 'reorder_level' => 20, 'brand' => 'GENERIC', 'group' => 'GOODS_FOOD'],
        ['code' => 'TEA-CTC-500G', 'name' => 'CTC Tea 500g', 'sku_prefix' => 'TEA', 'reorder_level' => 15, 'brand' => 'HIMALAYAN', 'group' => 'GOODS_FOOD'],
        ['code' => 'COFFEE-INST-200G', 'name' => 'Instant Coffee 200g', 'sku_prefix' => 'COFFEE', 'reorder_level' => 10, 'brand' => 'HIMALAYAN', 'group' => 'GOODS_FOOD'],
        ['code' => 'MILK-POWDER-500G', 'name' => 'Milk Powder 500g', 'sku_prefix' => 'MILK', 'reorder_level' => 10, 'brand' => 'HIMALAYAN', 'group' => 'GOODS_FOOD'],
        ['code' => 'BISCUIT-CREAM-200G', 'name' => 'Cream Biscuits 200g', 'sku_prefix' => 'BISCUIT', 'reorder_level' => 24, 'brand' => 'EVEREST', 'group' => 'GOODS_FOOD'],
        ['code' => 'SOAP-BATH-100G', 'name' => 'Bath Soap 100g', 'sku_prefix' => 'SOAP', 'reorder_level' => 24, 'brand' => 'EVEREST', 'group' => 'GOODS_PERSONAL_CARE'],
        ['code' => 'DETERGENT-1KG', 'name' => 'Detergent Powder 1kg', 'sku_prefix' => 'DETERG', 'reorder_level' => 12, 'brand' => 'EVEREST', 'group' => 'GOODS_PERSONAL_CARE'],
        ['code' => 'TOOTHPASTE-150G', 'name' => 'Toothpaste 150g', 'sku_prefix' => 'TOOTH', 'reorder_level' => 18, 'brand' => 'EVEREST', 'group' => 'GOODS_PERSONAL_CARE'],
        ['code' => 'SHAMPOO-200ML', 'name' => 'Shampoo 200ml', 'sku_prefix' => 'SHAMP', 'reorder_level' => 18, 'brand' => 'EVEREST', 'group' => 'GOODS_PERSONAL_CARE'],
        ['code' => 'NOTEBOOK-A5', 'name' => 'Notebook A5', 'sku_prefix' => 'NB-A5', 'reorder_level' => 30, 'brand' => 'GENERIC', 'group' => 'GOODS_STATIONERY'],
        ['code' => 'PEN-BALL-BLUE', 'name' => 'Ball Pen (Blue)', 'sku_prefix' => 'PEN-BL', 'reorder_level' => 50, 'brand' => 'GENERIC', 'group' => 'GOODS_STATIONERY'],
        ['code' => 'BATTERY-AA-4PK', 'name' => 'AA Battery (4 pack)', 'sku_prefix' => 'BATT-AA', 'reorder_level' => 20, 'brand' => 'CG', 'group' => 'GOODS_ELECTRONICS'],
        ['code' => 'BULB-LED-9W', 'name' => 'LED Bulb 9W', 'sku_prefix' => 'BULB-9W', 'reorder_level' => 12, 'brand' => 'CG', 'group' => 'GOODS_ELECTRONICS'],
        ['code' => 'CABLE-USB-C-1M', 'name' => 'USB-C Cable 1m', 'sku_prefix' => 'USB-C', 'reorder_level' => 15, 'brand' => 'CG', 'group' => 'GOODS_ELECTRONICS'],
    ];

    public function run(): void
    {
        $itemType = ItemType::on('company')->where('code', 'SIMPLE')->first();

        if ($itemType === null) {
            return;
        }

        $brandIds = Brand::on('company')->pluck('id', 'code');
        $groupIds = ItemGroup::on('company')->pluck('id', 'code');
        $vat13Id = TaxCategory::on('company')->where('name', 'VAT 13%')->value('id');
        $now = now();
        $rows = [];

        foreach (self::ITEMS as $definition) {
            $slug = strtolower(str_replace([' ', '_', '(', ')'], ['-', '-', '', ''], $definition['name']));

            $rows[] = [
                'code' => $definition['code'],
                'name' => $definition['name'],
                'slug' => $slug,
                'item_type_id' => $itemType->id,
                'brand_id' => $brandIds[$definition['brand']] ?? null,
                'item_group_id' => $groupIds[$definition['group']] ?? null,
                'tax_category_id' => $vat13Id,
                'sku_prefix' => $definition['sku_prefix'],
                'alias' => $definition['code'],
                'print_name' => $definition['name'],
                'description' => $definition['name'].' — seeded demo item.',
                'reorder_level' => $definition['reorder_level'],
                'track_inventory' => true,
                'is_self_manufactured' => false,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        Item::on('company')->upsert(
            $rows,
            ['code'],
            [
                'name', 'slug', 'item_type_id', 'brand_id', 'item_group_id', 'tax_category_id',
                'sku_prefix', 'alias', 'print_name', 'description', 'reorder_level',
                'track_inventory', 'is_self_manufactured', 'is_active', 'updated_at',
            ],
        );
    }
}
