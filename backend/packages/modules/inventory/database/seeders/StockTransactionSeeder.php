<?php

namespace Ibiz\Modules\Inventory\Database\Seeders;

use Ibiz\Modules\Inventory\Models\Stock\StockMaster;
use Ibiz\Modules\Inventory\Models\Stock\StockTransaction;
use Illuminate\Database\Seeder;

class StockTransactionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        StockMaster::query()->with('item')->each(function (StockMaster $stockMaster) {
            StockTransaction::firstOrCreate(
                [
                    'branch_id' => $stockMaster->branch_id,
                    'company_id' => $stockMaster->item->company_id,
                    'item_id' => $stockMaster->item_id,
                    'item_unit_id' => $stockMaster->item_unit_id,
                    'transaction_type' => 'in',
                    'transaction_date' => now()->toDateString(),
                ],
                [
                    'fiscal_year_id' => null,
                    'stock_master_id' => $stockMaster->id,
                    'quantity' => 1,
                    'unit_cost' => 0,
                    'total_cost' => 0,
                    'remarks' => 'Seed opening transaction',
                ]
            );
        });
    }
}
