<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Configurable unit types (room / bed / table / ward / station / …). A type is
 * a company-owned reference row: verticals may add their own, but the shared
 * defaults cover hospitality, hospital, school-hostel, cafe, bar and gaming.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('resource_types')) {
            return;
        }

        Schema::create('resource_types', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('name');
            $table->string('description', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active'], 'resource_types_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resource_types');
    }
};
