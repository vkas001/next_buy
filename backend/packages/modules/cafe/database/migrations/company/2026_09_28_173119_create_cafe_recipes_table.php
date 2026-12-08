<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A recipe (bill of materials) for a menu item: the ingredients to deplete
 * when the item sells. Opt-in per item — a menu item without a recipe simply
 * relies on its own inventory item.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cafe_recipes')) {
            return;
        }

        Schema::create('cafe_recipes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('menu_item_id')->unique()->constrained('cafe_menu_items')->cascadeOnDelete();
            $table->string('name')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cafe_recipes');
    }
};
