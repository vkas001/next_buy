<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chosen modifiers on an order line. The name and price delta are snapshotted
 * so a line stays readable and priced if the modifier catalog later changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cafe_order_line_modifiers')) {
            return;
        }

        Schema::create('cafe_order_line_modifiers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_line_id')->constrained('cafe_order_lines')->cascadeOnDelete();

            // Soft reference (no FK): the source modifier.
            $table->unsignedBigInteger('modifier_id')->nullable();

            $table->string('name');
            $table->bigInteger('price_delta_minor')->default(0);
            $table->timestamps();

            $table->index(['order_line_id'], 'cafe_order_line_modifiers_line_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cafe_order_line_modifiers');
    }
};
