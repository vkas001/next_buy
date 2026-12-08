<?php

use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Stock\StockBatch;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('stock_period_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(FiscalYear::class)->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->unsignedInteger('period')->default(0);
            $table->foreignIdFor(Item::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(ItemUnit::class, 'unit_id')->nullable()->constrained('item_units')->nullOnDelete();
            $table->foreignIdFor(StockBatch::class, 'batch_id')->nullable()->constrained('stock_batches')->nullOnDelete();
            $table->decimal('opening_quantity', 15, 3)->default(0);
            $table->decimal('closing_quantity', 15, 3)->default(0);
            $table->bigInteger('average_cost')->default(0);
            $table->bigInteger('closing_average_cost')->default(0);
            $table->bigInteger('total_value')->default(0);
            $table->timestamps();

            $table->unique(
                ['fiscal_year_id', 'branch_id', 'item_id', 'unit_id', 'batch_id', 'period'],
                'stock_period_balances_key_uq'
            );
            $table->index(['fiscal_year_id', 'item_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_period_balances');
    }
};
