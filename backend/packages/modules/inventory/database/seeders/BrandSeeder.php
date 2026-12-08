<?php

namespace Ibiz\Modules\Inventory\Database\Seeders;

use Ibiz\Modules\Inventory\Models\Brand;
use Illuminate\Database\Seeder;

/**
 * Seeds the canonical brand register into the ACTIVE company database.
 * Keyed by code; idempotent.
 */
class BrandSeeder extends Seeder
{
    /**
     * @var array<int, array{code: string, name: string, description: string}>
     */
    public const BRANDS = [
        ['code' => 'GENERIC', 'name' => 'Generic', 'description' => 'Unbranded / generic goods'],
        ['code' => 'HIMALAYAN', 'name' => 'Himalayan', 'description' => 'Himalayan consumer goods'],
        ['code' => 'EVEREST', 'name' => 'Everest', 'description' => 'Everest household & personal care'],
        ['code' => 'CG', 'name' => 'CG', 'description' => 'CG electronics & electricals'],
        ['code' => 'SAMSUNG', 'name' => 'Samsung', 'description' => 'Samsung electronics'],
    ];

    public function run(): void
    {
        foreach (self::BRANDS as $brand) {
            Brand::on('company')->updateOrCreate(
                ['code' => $brand['code']],
                $brand + ['is_active' => true],
            );
        }
    }
}
