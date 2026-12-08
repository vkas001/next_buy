<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Count lines (design §6 + §15 additions #3). Expected is snapshotted from the
 * stock master at count time; a blind count hides it until approval. On approve
 * the variance is posted as `adjustment_up`/`adjustment_down` through
 * StockMovementService and the resulting transaction id is stored here
 * (idempotency guard so a re-approve never double-posts).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('wh_stock_count_lines')) {
            return;
        }

        Schema::create('wh_stock_count_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stock_count_id')->constrained('wh_stock_counts')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignId('item_variant_id')->nullable()->constrained('item_variants')->nullOnDelete();
            $table->foreignId('item_unit_id')->nullable()->constrained('item_units')->nullOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('wh_locations')->nullOnDelete();

            $table->decimal('expected_quantity', 15, 3)->default(0);
            $table->decimal('counted_quantity', 15, 3)->nullable();
            $table->decimal('variance_quantity', 15, 3)->nullable();

            $table->bigInteger('unit_cost')->default(0);
            $table->foreignId('reason_id')->nullable()->constrained('wh_shrinkage_reasons')->nullOnDelete();
            $table->foreignId('stock_transaction_id')->nullable()->constrained('stock_transactions')->nullOnDelete();

            $table->text('notes')->nullable();
            $table->timestamp('counted_at')->nullable();
            $table->timestamps();

            $table->index(['stock_count_id', 'item_id'], 'wh_stock_count_lines_count_item_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wh_stock_count_lines');
    }
};
