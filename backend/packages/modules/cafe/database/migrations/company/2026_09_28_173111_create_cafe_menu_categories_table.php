<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cafe menu categories (the touch-menu columns/pages).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cafe_menu_categories')) {
            return;
        }

        Schema::create('cafe_menu_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code', 60)->unique();
            $table->string('description')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'sort_order'], 'cafe_menu_categories_active_sort_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cafe_menu_categories');
    }
};
