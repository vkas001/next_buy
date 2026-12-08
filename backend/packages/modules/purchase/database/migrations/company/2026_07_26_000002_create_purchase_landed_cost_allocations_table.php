<?php

use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Purchase\Models\GoodReceiptItem;
use Ibiz\Modules\Purchase\Models\PurchaseLandedCost;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The frozen per-line split of a landed cost, written at GRN confirm so the
     * allocation is auditable and never recomputed.
     */
    public function up(): void
    {
        Schema::create('purchase_landed_cost_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(PurchaseLandedCost::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(GoodReceiptItem::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(Item::class)->constrained()->cascadeOnDelete();

            // The line's allocation basis: value (accepted × unit_cost, minor
            // units) or quantity (accepted qty × 1000), depending on the rule.
            $table->bigInteger('basis_amount')->default(0);
            $table->bigInteger('allocated_amount')->default(0);

            $table->timestamps();

            $table->index(['purchase_landed_cost_id', 'good_receipt_item_id'], 'idx_landed_alloc_cost_item');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_landed_cost_allocations');
    }
};
