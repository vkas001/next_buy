<?php

use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Stock\StockTransaction;
use Ibiz\Modules\Inventory\Models\Stock\StockTransfer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(StockTransfer::class)->constrained()->cascadeOnDelete();
            $table->unsignedInteger('line_no');
            $table->foreignIdFor(Item::class)->constrained()->restrictOnDelete();
            $table->foreignIdFor(ItemUnit::class)->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('batch_id')->nullable()->index();
            $table->foreignIdFor(StockTransaction::class)->nullable()->constrained()->nullOnDelete();
            $table->foreignId('stock_transaction_in_id')->nullable()->constrained('stock_transactions')->nullOnDelete();
            $table->decimal('quantity', 15, 3);
            $table->bigInteger('rate')->default(0);
            $table->bigInteger('amount')->default(0);
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index('stock_transfer_id');
            $table->index('item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_transfer_items');
    }
};
