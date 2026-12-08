<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modifier groups (milk, shots, syrup, ice, sweetness, temperature, ...).
 * `selection_type` is single|multiple; min/max restrict a multiple group.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cafe_modifier_groups')) {
            return;
        }

        Schema::create('cafe_modifier_groups', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code', 60)->unique();
            $table->string('selection_type', 20)->default('single');
            $table->boolean('is_required')->default(false);
            $table->unsignedInteger('min_select')->default(0);
            $table->unsignedInteger('max_select')->default(1);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cafe_modifier_groups');
    }
};
