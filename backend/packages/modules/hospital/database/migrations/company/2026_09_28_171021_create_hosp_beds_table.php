<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A bed within a ward. `status` is the live occupancy state; `daily_rate_minor`
 * is a signed integer in minor units.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hosp_beds')) {
            return;
        }

        Schema::create('hosp_beds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ward_id')->constrained('hosp_wards')->cascadeOnDelete();
            $table->string('number', 40);
            $table->string('category', 60)->nullable(); // general|semi_private|private|icu
            $table->bigInteger('daily_rate_minor')->default(0);
            $table->string('status', 20)->default('available'); // available|occupied|maintenance
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['ward_id', 'number'], 'hosp_beds_ward_number_unique');
            $table->index(['status'], 'hosp_beds_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hosp_beds');
    }
};
