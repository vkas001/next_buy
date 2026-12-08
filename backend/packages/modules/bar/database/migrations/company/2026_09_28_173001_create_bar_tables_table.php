<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bar tables (physical service points). Occupancy status is maintained from
 * live tabs; `is_active` is a catalog flag for temporary closures.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bar_tables')) {
            return;
        }

        Schema::create('bar_tables', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code', 60)->unique();
            $table->string('area', 120)->nullable();
            $table->unsignedInteger('seats')->default(0);
            $table->string('status', 20)->default('free');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'is_active'], 'bar_tables_status_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bar_tables');
    }
};
