<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cafe production stations (kitchen, bar, ...). A menu item routes its KOT to
 * one station; the KDS/BDS terminal owns the tickets posted to it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cafe_stations')) {
            return;
        }

        Schema::create('cafe_stations', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code', 60)->unique();
            $table->string('type', 20)->default('kitchen');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'sort_order'], 'cafe_stations_active_sort_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cafe_stations');
    }
};
