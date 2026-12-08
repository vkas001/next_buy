<?php

namespace Ibiz\Modules\Inventory\Database\Seeders;

use Ibiz\Modules\Inventory\Models\Item\VariantAttribute;
use Illuminate\Database\Seeder;

/**
 * Seeds the canonical variant attributes (Size, Color, RAM, Storage, …) into
 * the ACTIVE company database. Keyed by slug; idempotent.
 */
class VariantAttributeSeeder extends Seeder
{
    /**
     * @var array<int, array{name: string, slug: string, code: string, display_type: string, is_color?: bool}>
     */
    public const ATTRIBUTES = [
        ['name' => 'CPU', 'slug' => 'cpu', 'code' => 'CPU', 'display_type' => 'select'],
        ['name' => 'RAM', 'slug' => 'ram', 'code' => 'RAM', 'display_type' => 'select'],
        ['name' => 'Storage', 'slug' => 'storage', 'code' => 'STORAGE', 'display_type' => 'select'],
        ['name' => 'Color', 'slug' => 'color', 'code' => 'COLOR', 'display_type' => 'image', 'is_color' => true],
        ['name' => 'Size', 'slug' => 'size', 'code' => 'SIZE', 'display_type' => 'button'],
        ['name' => 'Material', 'slug' => 'material', 'code' => 'MATERIAL', 'display_type' => 'select'],
        ['name' => 'Style', 'slug' => 'style', 'code' => 'STYLE', 'display_type' => 'select'],
        ['name' => 'Screen Size', 'slug' => 'screen-size', 'code' => 'SCREEN_SIZE', 'display_type' => 'button'],
        ['name' => 'Operating System', 'slug' => 'operating-system', 'code' => 'OS', 'display_type' => 'select'],
        ['name' => 'Battery Capacity', 'slug' => 'battery-capacity', 'code' => 'BATTERY_CAPACITY', 'display_type' => 'select'],
    ];

    public function run(): void
    {
        foreach (self::ATTRIBUTES as $order => $attribute) {
            VariantAttribute::on('company')->updateOrCreate(
                ['slug' => $attribute['slug']],
                array_merge($attribute, [
                    'is_color' => $attribute['is_color'] ?? false,
                    'is_required' => true,
                    'is_filterable' => true,
                    'sort_order' => $order,
                ]),
            );
        }
    }
}
