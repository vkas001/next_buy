<?php

use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Item\ItemVariant;
use Ibiz\Modules\Inventory\Models\Stock\StockAdjustment;
use Ibiz\Modules\Inventory\Models\Stock\StockBatch;
use Ibiz\Modules\Inventory\Models\Stock\StockTransaction;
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
        Schema::create('stock_adjustment_items', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(StockAdjustment::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(Item::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(ItemVariant::class)->nullable()->constrained('item_variants')->nullOnDelete();
            $table->index('item_variant_id', 'stock_adjustment_items_variant_index');
            $table->foreignIdFor(ItemUnit::class)->constrained()->restrictOnDelete();
            $table->foreignIdFor(StockBatch::class)->nullable()->constrained()->nullOnDelete();

            $table->foreignIdFor(StockTransaction::class)->nullable()->constrained()->nullOnDelete();

            $table->decimal('quantity', 15, 3);
            $table->bigInteger('unit_cost');
            $table->bigInteger('total_cost')->virtualAs('CAST(quantity * unit_cost AS SIGNED)');

            $table->text('reason')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_adjustment_items');
    }
};
