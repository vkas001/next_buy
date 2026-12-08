<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Active stock reservations (branch-scoped). `stock_masters.reserved_quantity`
     * is the aggregate of `active` rows; release/consume mutate the rows and the
     * aggregate together inside one company transaction (design §8 / R4).
     */
    public function up(): void
    {
        if (Schema::hasTable('stock_reservations')) {
            return;
        }

        Schema::create('stock_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignId('item_variant_id')->nullable()->constrained('item_variants')->nullOnDelete();
            $table->foreignId('item_unit_id')->nullable()->constrained('item_units')->nullOnDelete();

            // Main-unit quantity reserved.
            $table->decimal('quantity', 15, 3);

            $table->string('reference_type', 50);
            $table->unsignedBigInteger('reference_id');

            $table->string('status', 20)->default('active');
            $table->timestamp('released_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->foreignId('created_by')->nullable()->nullOnDelete();

            $table->timestamps();

            $table->index(['reference_type', 'reference_id'], 'stock_reservations_ref_index');
            $table->index(['branch_id', 'item_id', 'item_variant_id', 'status'], 'stock_reservations_ctx_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_reservations');
    }
};
