<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A playable gaming station (PC / console / VR / table). `hourly_rate_minor`
 * is a signed integer in minor units (NPR paisa) and is snapshotted onto a
 * session when it starts. `status` is the live floor state.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('gz_stations')) {
            return;
        }

        Schema::create('gz_stations', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code', 60)->unique();
            $table->string('station_type', 20)->default('pc'); // pc|console|vr|table
            $table->bigInteger('hourly_rate_minor')->default(0);
            $table->string('status', 20)->default('free'); // free|in_use|maintenance
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['station_type', 'status'], 'gz_stations_type_status_index');
            $table->index(['is_active'], 'gz_stations_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gz_stations');
    }
};
