<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Order lines. `item_id` is a SOFT reference (no cross-module FK) to an
 * inventory item; the description is stored so a line stays readable if the
 * item is renamed or removed. Quantity is decimal(19,3); money is integer
 * minor units.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cafe_order_lines')) {
            return;
        }

        Schema::create('cafe_order_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('cafe_orders')->cascadeOnDelete();

            // Soft reference (no FK): inventory item.
            $table->unsignedBigInteger('item_id')->nullable();
            // Soft reference (no FK): the menu item the line was ordered from.
            $table->unsignedBigInteger('menu_item_id')->nullable();

            $table->string('description')->nullable();
            $table->decimal('quantity', 19, 3)->default(1);
            // `base_price_minor` is the menu item base (or the typed price for
            // ad-hoc lines); `unit_price_minor` is base + modifier deltas.
            $table->bigInteger('base_price_minor')->default(0);
            $table->bigInteger('unit_price_minor')->default(0);
            $table->bigInteger('amount_minor')->default(0);
            $table->timestamps();

            $table->index(['order_id'], 'cafe_order_lines_order_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cafe_order_lines');
    }
};
