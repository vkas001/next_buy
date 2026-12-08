<?php

use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Item\ItemVariant;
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
        Schema::create('opening_stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Branch::class)->nullable()->constrained()->nullOnDelete();
            $table->foreignIdFor(Item::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(ItemVariant::class)->nullable()->constrained()->nullOnDelete();

            // Batch/Lot tracking (optional)
            $table->string('batch_number')->nullable()->index();
            $table->date('expiry_date')->nullable();
            $table->date('manufacturing_date')->nullable();

            // Stock quantities (using decimal for precision)
            $table->decimal('quantity', 15, 3)->default(0);
            $table->bigInteger('unit_cost')->default(0);
            $table->bigInteger('total_value')->virtualAs('CAST(quantity * unit_cost AS SIGNED)'); // minor units
            $table->foreignIdFor(ItemUnit::class)->constrained()->cascadeOnDelete();

            // Fiscal period tracking
            $table->foreignIdFor(FiscalYear::class)->constrained()->cascadeOnDelete();

            // Status and locking
            $table->boolean('is_locked')->default(false);
            $table->timestamp('locked_at')->nullable();
            $table->string('locked_by')->nullable();

            // Audit fields
            $table->timestamp('recorded_at')->useCurrent();
            $table->string('recorded_by');
            $table->timestamp('verified_at')->nullable();
            $table->string('verified_by')->nullable();
            $table->text('notes')->nullable();

            $table->timestamps();

            // CRITICAL: Ensure opening stock is recorded ONCE per branch+item+variant+batch+period
            $table->unique(['branch_id', 'item_id', 'item_variant_id', 'batch_number', 'fiscal_year_id', 'item_unit_id'], 'opening_stocks_variant_uq');

            // Indexes for performance
            $table->index('item_id');
            $table->index(['branch_id', 'fiscal_year_id', 'item_id'], 'idx_os_ctx_item');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('opening_stocks');
    }
};
