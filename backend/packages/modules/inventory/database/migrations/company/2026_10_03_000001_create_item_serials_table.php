<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Serial tracking (company tier). One row per physical serialised unit of an
 * item, created on inbound and marked issued on outbound. Only used by item
 * types with `has_serial_numbers = true`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_serials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->unsignedBigInteger('item_variant_id')->nullable();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('serial_number', 190);
            $table->string('status', 16)->default('in_stock'); // in_stock | issued
            $table->unsignedBigInteger('stock_batch_id')->nullable();
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->timestamps();

            $table->unique(['item_id', 'item_variant_id', 'serial_number'], 'item_serials_unique');
            $table->index(['item_id', 'status']);
            $table->index('serial_number');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('item_serials');
    }
};
