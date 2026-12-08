<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cafe menu items. `item_id` is a SOFT reference (no cross-module FK) to an
 * inventory item the sale line bills against; `base_price_minor` is the menu
 * price before modifier deltas (integer minor units). `station_id` routes the
 * item's KOT to a production station.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cafe_menu_items')) {
            return;
        }

        Schema::create('cafe_menu_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('category_id')->nullable()->constrained('cafe_menu_categories')->nullOnDelete();
            $table->foreignId('station_id')->nullable()->constrained('cafe_stations')->nullOnDelete();

            // Soft reference (no FK): inventory item.
            $table->unsignedBigInteger('item_id')->nullable();

            $table->string('name');
            $table->string('code', 60)->unique();
            $table->string('description')->nullable();
            $table->bigInteger('base_price_minor')->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['category_id', 'is_active'], 'cafe_menu_items_category_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cafe_menu_items');
    }
};
