<?php

use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Stock\StockBatch;
use Ibiz\Modules\Purchase\Models\GoodReceiptNote;
use Ibiz\Modules\Purchase\Models\PurchaseOrderItem;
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
        Schema::create('good_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(GoodReceiptNote::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(PurchaseOrderItem::class)->nullable()->constrained()->nullOnDelete();
            $table->foreignIdFor(Item::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(ItemUnit::class)->constrained()->restrictOnDelete();
            $table->foreignIdFor(StockBatch::class)->nullable()->constrained()->nullOnDelete();

            $table->decimal('quantity_received', 15, 3);
            $table->decimal('quantity_accepted', 15, 3);
            $table->decimal('quantity_rejected', 15, 3)->default(0);
            $table->string('rejection_reason')->nullable();

            $table->bigInteger('unit_cost');
            $table->bigInteger('subtotal');

            // Landed cost folded into this line at GRN confirm (design §15):
            // total minor units allocated to the line, over and above unit_cost.
            $table->bigInteger('landed_cost_amount')->default(0);

            $table->string('batch_number')->nullable();  // Temporary batch number before StockBatch created
            $table->date('manufacturing_date')->nullable();
            $table->date('expiry_date')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('good_receipt_items');
    }
};
