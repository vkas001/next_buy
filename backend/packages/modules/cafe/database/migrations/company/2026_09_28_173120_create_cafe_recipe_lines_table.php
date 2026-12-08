<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recipe ingredient lines. `ingredient_item_id` is a SOFT reference to an
 * inventory item; `quantity` is per one unit of the menu item (decimal(19,3)).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cafe_recipe_lines')) {
            return;
        }

        Schema::create('cafe_recipe_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_id')->constrained('cafe_recipes')->cascadeOnDelete();

            // Soft reference (no FK): inventory ingredient item.
            $table->unsignedBigInteger('ingredient_item_id');
            $table->unsignedBigInteger('unit_id')->nullable();
            $table->decimal('quantity', 19, 3)->default(0);
            $table->timestamps();

            $table->index(['recipe_id'], 'cafe_recipe_lines_recipe_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cafe_recipe_lines');
    }
};
