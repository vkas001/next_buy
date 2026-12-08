<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A POS order placed against a tab. `order_no` is gapless via masters
 * numbering; `total_minor` is always recomputed server-side from the lines.
 * `terminal_id` is a SOFT reference (no cross-module FK).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bar_orders')) {
            return;
        }

        Schema::create('bar_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tab_id')->constrained('bar_tabs')->cascadeOnDelete();
            $table->string('order_no', 60)->unique();
            $table->string('type', 20)->default('dine_in');

            // Soft reference (no FK): POS terminal.
            $table->unsignedBigInteger('terminal_id')->nullable();

            $table->string('status', 20)->default('open');
            $table->bigInteger('total_minor')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tab_id', 'status'], 'bar_orders_tab_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bar_orders');
    }
};
