<?php

namespace Ibiz\Modules\Inventory\Database\Seeders;

use Ibiz\Modules\Inventory\Models\Item\ItemType;
use Illuminate\Database\Seeder;

class ItemTypeSeeder extends Seeder
{
    public function run(): void
    {
        $defaultTypes = [
            [
                'name' => 'Simple',
                'slug' => 'simple',
                'code' => 'SIMPLE',
                'description' => 'Standard item with no variants',
                'has_variants' => false,
                'has_attributes' => false,
                'track_inventory' => true,
                'has_serial_numbers' => false,
                'has_expiry' => false,
                'is_physical' => true,
                'pricing_type' => 'simple',
                'icon' => 'fa-box',
                'color' => '#10B981',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'name' => 'Variable',
                'slug' => 'variable',
                'code' => 'VARIABLE',
                'description' => 'Item with multiple variants (size, color, etc.)',
                'has_variants' => true,
                'has_attributes' => true,
                'track_inventory' => true,
                'has_serial_numbers' => false,
                'has_expiry' => false,
                'is_physical' => true,
                'pricing_type' => 'tiered',
                'icon' => 'fa-palette',
                'color' => '#3B82F6',
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'name' => 'Bundle',
                'slug' => 'bundle',
                'code' => 'BUNDLE',
                'description' => 'Collection of multiple items sold together',
                'has_variants' => false,
                'has_attributes' => false,
                'track_inventory' => false,
                'has_serial_numbers' => false,
                'has_expiry' => false,
                'is_physical' => true,
                'pricing_type' => 'simple',
                'icon' => 'fa-cubes',
                'color' => '#F59E0B',
                'sort_order' => 3,
                'is_active' => true,
            ],
            [
                'name' => 'Digital',
                'slug' => 'digital',
                'code' => 'DIGITAL',
                'description' => 'Downloadable/Digital item',
                'has_variants' => false,
                'has_attributes' => false,
                'track_inventory' => false,
                'has_serial_numbers' => true,
                'has_expiry' => false,
                'is_physical' => false,
                'pricing_type' => 'simple',
                'icon' => 'fa-download',
                'color' => '#8B5CF6',
                'sort_order' => 4,
                'is_active' => true,
            ],
            [
                'name' => 'Service',
                'slug' => 'service',
                'code' => 'SERVICE',
                'description' => 'Service based item (non-inventory)',
                'has_variants' => false,
                'has_attributes' => false,
                'track_inventory' => false,
                'has_serial_numbers' => false,
                'has_expiry' => false,
                'is_physical' => false,
                'pricing_type' => 'simple',
                'icon' => 'fa-hand-sparkles',
                'color' => '#EC4899',
                'sort_order' => 5,
                'is_active' => true,
            ],
        ];

        foreach ($defaultTypes as $type) {
            ItemType::on('company')->updateOrCreate(
                ['code' => $type['code']],
                $type,
            );
        }
    }
}
