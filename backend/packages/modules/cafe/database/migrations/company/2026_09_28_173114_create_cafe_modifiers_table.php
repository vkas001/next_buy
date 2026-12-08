<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modifiers within a group. `price_delta_minor` is a signed integer minor-unit
 * delta added to the menu item's base price (may be 0 or negative).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cafe_modifiers')) {
            return;
        }

        Schema::create('cafe_modifiers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('modifier_group_id')->constrained('cafe_modifier_groups')->cascadeOnDelete();
            $table->string('name');
            $table->bigInteger('price_delta_minor')->default(0);
            $table->boolean('is_default')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['modifier_group_id', 'sort_order'], 'cafe_modifiers_group_sort_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cafe_modifiers');
    }
};
