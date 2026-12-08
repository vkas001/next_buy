<?php

use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemVariant;
use Ibiz\Modules\Setup\Models\Branch;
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
        Schema::create('stock_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Branch::class)->nullable()->constrained()->nullOnDelete();
            $table->foreignIdFor(Item::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(ItemVariant::class)->nullable()->constrained()->nullOnDelete();

            $table->string('batch_number', 100);
            $table->string('supplier_batch_number', 100)->nullable();
            $table->date('manufacturing_date')->nullable();
            $table->date('expiry_date')->nullable();
            $table->date('received_date');

            // Quantities
            $table->decimal('initial_quantity', 15, 3);
            $table->decimal('current_quantity', 15, 3);
            $table->bigInteger('unit_cost');

            // Status
            $table->enum('status', ['active', 'expired', 'depleted', 'blocked'])->default('active');

            // Document reference
            $table->string('reference_type', 50)->nullable();  // PURCHASE_ORDER, GRN
            $table->unsignedBigInteger('reference_id')->nullable();

            $table->timestamps();

            $table->unique(['branch_id', 'item_id', 'item_variant_id', 'batch_number'], 'stock_batches_branch_batch_uq');
            $table->index(['expiry_date', 'status']);
            $table->index(['item_id', 'status']);
            $table->index(['reference_type', 'reference_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_batches');
    }
};
