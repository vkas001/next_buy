<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A cafe / restaurant order (dine-in, takeaway or delivery). `order_no` is
 * gapless via masters numbering; `total_minor` is always recomputed
 * server-side from the lines.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cafe_orders')) {
            return;
        }

        Schema::create('cafe_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('table_id')->nullable()->constrained('cafe_tables')->nullOnDelete();
            $table->string('order_no', 60)->unique();
            $table->string('type', 20)->default('dine_in');
            $table->string('status', 20)->default('open');
            $table->bigInteger('total_minor')->default(0);
            // Optional gratuity captured at tender; folded onto the posted sale
            // as a bill-sundry addition so it flows through the core pipeline.
            $table->bigInteger('tip_minor')->default(0);
            // The core POS sale this order posted on completion (composition
            // seam: cafe → sales/accounting/inventory). Null until completed.
            $table->foreignId('sales_document_id')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['table_id', 'status'], 'cafe_orders_table_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cafe_orders');
    }
};
