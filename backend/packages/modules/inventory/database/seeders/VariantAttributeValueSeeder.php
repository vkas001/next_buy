<?php

namespace Ibiz\Modules\Inventory\Database\Seeders;

use Ibiz\Modules\Inventory\Models\Item\VariantAttribute;
use Ibiz\Modules\Inventory\Models\Item\VariantAttributeValue;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Seeds the allowed values for each variant attribute into the ACTIVE company
 * database (e.g. Size → S/M/L, Color → Black/White). Keyed by attribute+value.
 */
class VariantAttributeValueSeeder extends Seeder
{
    /**
     * @var array<string, array<int, string>>
     */
    public const VALUES_BY_SLUG = [
        'cpu' => ['Intel i5', 'Intel i7', 'Intel i9', 'AMD Ryzen 5', 'AMD Ryzen 7', 'AMD Ryzen 9', 'Apple M1', 'Apple M2', 'Apple M3'],
        'ram' => ['4 GB', '8 GB', '16 GB', '32 GB', '64 GB'],
        'storage' => ['128 GB', '256 GB', '512 GB', '1 TB', '2 TB'],
        'color' => ['Black', 'White', 'Silver', 'Gray', 'Blue', 'Red', 'Green'],
        'size' => ['XS', 'S', 'M', 'L', 'XL', 'XXL'],
        'material' => ['Cotton', 'Polyester', 'Wool', 'Silk', 'Leather', 'Nylon'],
        'style' => ['Casual', 'Formal', 'Sport', 'Classic', 'Modern'],
        'screen-size' => ['13.3"', '14"', '15.6"', '16"', '17.3"'],
        'operating-system' => ['Windows 11', 'macOS', 'Linux', 'Chrome OS'],
        'battery-capacity' => ['3000 mAh', '4000 mAh', '5000 mAh', '6000 mAh'],
    ];

    public function run(): void
    {
        foreach (self::VALUES_BY_SLUG as $slug => $values) {
            $attribute = VariantAttribute::on('company')->where('slug', $slug)->first();

            if ($attribute === null) {
                continue;
            }

            foreach ($values as $index => $value) {
                VariantAttributeValue::on('company')->updateOrCreate(
                    ['variant_attribute_id' => $attribute->id, 'value' => $value],
                    [
                        'label' => $value,
                        'slug' => Str::slug($value),
                        'sort_weight' => $index,
                        'sort_order' => $index,
                        'is_active' => true,
                    ],
                );
            }
        }
    }
}
