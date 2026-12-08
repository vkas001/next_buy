<?php

namespace Ibiz\Modules\Inventory\Database\Seeders;

use Ibiz\Modules\Inventory\Models\Brand;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemGroup;
use Ibiz\Modules\Inventory\Models\Item\ItemType;
use Ibiz\Modules\Inventory\Models\Item\ItemVariant;
use Ibiz\Modules\Inventory\Models\Item\ItemVariantAttributeLink;
use Ibiz\Modules\Inventory\Models\Item\VariantAttribute;
use Ibiz\Modules\Inventory\Models\Item\VariantAttributeValue;
use Ibiz\Modules\Masters\Models\TaxCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Seeds variant parent items and their generated variants into the ACTIVE
 * company database (e.g. Cotton T-Shirt by Size × Color, Pro Laptop by
 * RAM × Storage), linking each variant to its attribute values.
 *
 * Requires the global variant attribute/value seeders to have run first.
 */
class ItemVariantSeeder extends Seeder
{
    /**
     * @var array<int, array{
     *     code: string,
     *     name: string,
     *     slug: string,
     *     sku_prefix: string,
     *     base_price: int,
     *     brand: string,
     *     group: string,
     *     axes: array<string, array<int, string>>
     * }>
     */
    public const VARIANT_ITEMS = [
        [
            'code' => 'TSHIRT-COTTON',
            'name' => 'Cotton T-Shirt',
            'slug' => 'cotton-t-shirt',
            'sku_prefix' => 'TSHIRT',
            'base_price' => 1200,
            'brand' => 'GENERIC',
            'group' => 'GOODS_GENERAL',
            'axes' => ['size' => ['S', 'M', 'L'], 'color' => ['Black', 'White']],
        ],
        [
            'code' => 'LAPTOP-PRO',
            'name' => 'Pro Laptop',
            'slug' => 'pro-laptop',
            'sku_prefix' => 'LAPTOP',
            'base_price' => 120000,
            'brand' => 'SAMSUNG',
            'group' => 'GOODS_ELECTRONICS',
            'axes' => ['ram' => ['8 GB', '16 GB'], 'storage' => ['256 GB', '512 GB']],
        ],
    ];

    public function run(): void
    {
        $variantType = ItemType::on('company')->where('code', 'VARIABLE')->first();

        if ($variantType === null) {
            return;
        }

        $brandIds = Brand::on('company')->pluck('id', 'code');
        $groupIds = ItemGroup::on('company')->pluck('id', 'code');
        $vat13Id = TaxCategory::on('company')->where('name', 'VAT 13%')->value('id');

        foreach (self::VARIANT_ITEMS as $definition) {
            $item = Item::on('company')->updateOrCreate(
                ['code' => $definition['code']],
                [
                    'item_type_id' => $variantType->id,
                    'brand_id' => $brandIds[$definition['brand']] ?? null,
                    'item_group_id' => $groupIds[$definition['group']] ?? null,
                    'tax_category_id' => $vat13Id,
                    'name' => $definition['name'],
                    'slug' => $definition['slug'],
                    'sku_prefix' => $definition['sku_prefix'],
                    'alias' => $definition['code'],
                    'print_name' => $definition['name'],
                    'description' => $definition['name'].' — seeded variant item.',
                    'reorder_level' => 5,
                    'track_inventory' => true,
                    'is_self_manufactured' => false,
                    'is_active' => true,
                ],
            );

            $axes = $this->resolveAxes($definition['axes']);

            if ($axes === []) {
                continue;
            }

            $order = 0;

            foreach ($this->combinations($axes) as $combination) {
                $labels = array_map(static fn (array $axis): string => $axis['value']->value, $combination);
                $sku = $definition['sku_prefix'].'-'.implode('-', array_map(
                    static fn (string $label): string => Str::upper(Str::slug($label)),
                    $labels,
                ));

                $variant = ItemVariant::on('company')->updateOrCreate(
                    ['sku' => $sku],
                    [
                        'item_id' => $item->id,
                        'variant_name' => $definition['name'].' - '.implode(' / ', $labels),
                        'attr_value_1' => $labels[0] ?? null,
                        'attr_value_2' => $labels[1] ?? null,
                        'attr_value_3' => $labels[2] ?? null,
                        'variant_attributes' => collect($combination)
                            ->mapWithKeys(static fn (array $axis): array => [$axis['attribute']->slug => $axis['value']->value])
                            ->all(),
                        'track_inventory' => true,
                        'is_active' => true,
                        'is_default' => $order === 0,
                        'sort_order' => $order,
                        'purchase_price' => $definition['base_price'],
                        'sale_price' => (int) round($definition['base_price'] * 1.25),
                        'mrp' => (int) round($definition['base_price'] * 1.3),
                        'min_sale_price' => (int) round($definition['base_price'] * 1.2),
                    ],
                );

                foreach ($combination as $axis) {
                    ItemVariantAttributeLink::on('company')->updateOrCreate(
                        ['item_variant_id' => $variant->id, 'variant_attribute_id' => $axis['attribute']->id],
                        ['variant_attribute_value_id' => $axis['value']->id],
                    );
                }

                $order++;
            }
        }
    }

    /**
     * @param  array<string, array<int, string>>  $axes
     * @return array<int, array{attribute: VariantAttribute, values: Collection<int, VariantAttributeValue>}>
     */
    private function resolveAxes(array $axes): array
    {
        $resolved = [];

        foreach ($axes as $slug => $values) {
            $attribute = VariantAttribute::on('company')->where('slug', $slug)->first();

            if ($attribute === null) {
                continue;
            }

            $attributeValues = VariantAttributeValue::on('company')
                ->where('variant_attribute_id', $attribute->id)
                ->whereIn('value', $values)
                ->get()
                ->sortBy(static fn (VariantAttributeValue $value): int => array_search($value->value, $values, true))
                ->values();

            if ($attributeValues->isEmpty()) {
                continue;
            }

            $resolved[] = ['attribute' => $attribute, 'values' => $attributeValues];
        }

        return $resolved;
    }

    /**
     * @param  array<int, array{attribute: VariantAttribute, values: Collection<int, VariantAttributeValue>}>  $axes
     * @return array<int, array<int, array{attribute: VariantAttribute, value: VariantAttributeValue}>>
     */
    private function combinations(array $axes): array
    {
        $combinations = [[]];

        foreach ($axes as $axis) {
            $next = [];

            foreach ($combinations as $combination) {
                foreach ($axis['values'] as $value) {
                    $next[] = array_merge($combination, [['attribute' => $axis['attribute'], 'value' => $value]]);
                }
            }

            $combinations = $next;
        }

        return $combinations;
    }
}
