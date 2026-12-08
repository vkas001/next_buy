<?php

use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Item\ItemVariant;
use Ibiz\Modules\Inventory\Models\Stock\StockBatch;
use Ibiz\Modules\Inventory\Models\Stock\StockMaster;
use Ibiz\Modules\Masters\Models\FiscalYear;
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
        Schema::create('stock_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_number', 50)->unique();
            $table->foreignIdFor(FiscalYear::class)->nullable()->constrained()->nullOnDelete();
            $table->foreignIdFor(Branch::class)->nullable()->constrained()->nullOnDelete();
            $table->foreignIdFor(Item::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(ItemVariant::class)->nullable()->constrained()->nullOnDelete();
            $table->index('item_variant_id', 'stock_transactions_item_variant_id_index');
            $table->foreignIdFor(ItemUnit::class)->nullable()->constrained()->nullOnDelete();
            $table->foreignId('stock_transaction_type_id')->constrained('stock_transaction_types')->restrictOnDelete();
            $table->foreignIdFor(StockBatch::class)->nullable()->constrained()->nullOnDelete();
            $table->foreignIdFor(StockMaster::class)->nullable()->constrained()->nullOnDelete();

            // Optional bin-level location (warehouse module, design §15). Nullable
            // so branch-level movements stay the default; no FK because
            // wh_locations is created by the warehouse module migration set.
            $table->unsignedBigInteger('location_id')->nullable();
            $table->index('location_id', 'stock_transactions_location_id_index');

            // Transaction details
            $table->decimal('quantity', 15, 3);
            $table->decimal('quantity_in_unit', 15, 3)->default(0);
            $table->bigInteger('unit_cost');
            $table->bigInteger('total_cost')->virtualAs('CAST(quantity * unit_cost AS SIGNED)');
            $table->bigInteger('unit_price')->nullable();
            $table->bigInteger('total_price')->nullable();
            $table->decimal('quantity_in', 15, 3)->default(0);
            $table->decimal('quantity_out', 15, 3)->default(0);
            $table->decimal('balance_quantity', 15, 3)->default(0);

            // Reference to source documents
            $table->string('reference_type', 50);
            $table->unsignedBigInteger('reference_id');
            $table->string('reference_number', 100)->nullable()->index();

            // Additional info
            $table->text('narration')->nullable();
            $table->text('notes')->nullable();
            $table->json('meta_data')->nullable();

            // Status
            $table->enum('status', ['draft', 'confirmed', 'cancelled', 'reversed'])->default('confirmed');

            // Dates
            $table->timestamp('transaction_date');
            $table->date('movement_date_en')->nullable();
            $table->string('movement_date_np', 20)->nullable();

            // Audit
            $table->foreignId('created_by')->cascadeOnDelete();
            $table->foreignId('cancelled_by')->nullable()->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason')->nullable();

            $table->timestamps();

            // Indexes
            $table->index(['item_id', 'transaction_date']);
            $table->index(['item_id', 'movement_date_en'], 'idx_st_item_date');
            $table->index(['branch_id', 'fiscal_year_id', 'item_id'], 'idx_st_ctx_item');
            $table->index(['reference_type', 'reference_id']);
            $table->index(['stock_batch_id']);
            $table->index(['status', 'transaction_date']);
            $table->index(['stock_master_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_transactions');
    }
};
