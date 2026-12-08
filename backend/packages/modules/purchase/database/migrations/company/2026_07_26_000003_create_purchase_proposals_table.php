<?php

use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Purchase\Models\PurchaseOrder;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Auto-reorder proposals (inventory design §7): generated from
     * `stock_masters` where available ≤ reorder level, converted to a draft PO
     * on demand. Regeneration replaces the open rows for a scope.
     */
    public function up(): void
    {
        Schema::create('purchase_proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Branch::class)->nullable()->constrained()->nullOnDelete();
            $table->foreignIdFor(Item::class)->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('item_variant_id')->nullable();

            // Supplier ledger account lives in the tenant DB; nullable because
            // an item has no default supplier, so it is chosen at conversion.
            $table->unsignedBigInteger('supplier_account_id')->nullable();

            $table->decimal('available_quantity', 15, 3)->default(0);
            $table->decimal('reorder_level', 15, 3)->default(0);
            $table->decimal('target_quantity', 15, 3)->default(0);
            $table->decimal('suggested_quantity', 15, 3)->default(0);

            $table->enum('status', ['open', 'converted', 'dismissed'])->default('open');
            $table->foreignIdFor(PurchaseOrder::class)->nullable()->constrained()->nullOnDelete();
            $table->timestamp('generated_at')->nullable();

            $table->timestamps();

            $table->index(['status', 'branch_id'], 'idx_proposal_status_branch');
            $table->index(['item_id', 'status'], 'idx_proposal_item_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_proposals');
    }
};
