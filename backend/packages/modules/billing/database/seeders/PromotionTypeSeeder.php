<?php

namespace Ibiz\Modules\Billing\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PromotionTypeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('promotion_types')->insert([
            ['code' => 'BOGO', 'name' => 'Buy One Get One', 'calculation_class' => 'BogoPromotion'],
            ['code' => 'BUY_X_GET_Y', 'name' => 'Buy X Get Y Free', 'calculation_class' => 'BuyXGetYPromotion'],
            ['code' => 'BUY_X_GET_Y_DISCOUNT', 'name' => 'Buy X Get Y% Discount', 'calculation_class' => 'BuyXGetYDiscountPromotion'],
            ['code' => 'SPEND_GET', 'name' => 'Spend ₹X Get ₹Y Off', 'calculation_class' => 'SpendGetPromotion'],
            ['code' => 'COMBO_DEAL', 'name' => 'Combo Deal (X + Y)', 'calculation_class' => 'ComboPromotion'],
            ['code' => 'BULK_DISCOUNT', 'name' => 'Bulk Quantity Discount', 'calculation_class' => 'BulkDiscountPromotion'],
            ['code' => 'FREE_ITEM', 'name' => 'Free Item with Purchase', 'calculation_class' => 'FreeItemPromotion'],
        ]);
    }
}
