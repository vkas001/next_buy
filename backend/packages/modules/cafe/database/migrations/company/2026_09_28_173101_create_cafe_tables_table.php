<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cafe / restaurant tables (physical service points). Occupancy status is
 * maintained from live orders; `is_active` is a catalog flag.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cafe_tables')) {
            return;
        }

        Schema::create('cafe_tables', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code', 60)->unique();
            $table->string('area', 120)->nullable();
            $table->unsignedInteger('seats')->default(0);
            $table->string('status', 20)->default('free');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'is_active'], 'cafe_tables_status_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cafe_tables');
    }
};
