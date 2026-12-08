<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A bill of materials header. `product_item_id` is a SOFT reference to an
 * inventory item (no cross-module FK) — isolation is by database tier.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mfg_boms')) {
            return;
        }

        Schema::create('mfg_boms', function (Blueprint $table): void {
            $table->id();

            // Soft reference to inventory.items (never a cross-module FK).
            $table->unsignedBigInteger('product_item_id')->nullable();

            $table->string('name');
            $table->string('code', 60)->unique();
            $table->decimal('output_quantity', 19, 3)->default(1);
            $table->boolean('is_active')->default(true);

            $table->timestamps();
            $table->softDeletes();

            $table->index('product_item_id', 'mfg_boms_product_item_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mfg_boms');
    }
};
