<?php

namespace Ibiz\Modules\Inventory\Database\Seeders;

use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Illuminate\Database\Seeder;

/**
 * Gives every item a primary "Piece" unit (PCS). Idempotent via firstOrCreate.
 */
class ItemUnitSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        foreach (Item::on('company')->get() as $item) {
            ItemUnit::on('company')->firstOrCreate(
                ['item_id' => $item->id, 'short_name' => 'PCS'],
                [
                    'name' => 'Piece',
                    'short_name' => 'PCS',
                    'conversion_factor' => 1,
                    'is_main' => true,
                    'is_active' => true,
                    'category' => 'count',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            );
        }
    }
}
