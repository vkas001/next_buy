<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A routing target on the kitchen/bar floor. Tickets are routed to a station
 * and appear on that station's display board.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('kds_stations')) {
            return;
        }

        Schema::create('kds_stations', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code', 60)->unique();
            $table->string('station_type', 20)->default('kitchen'); // kitchen|bar
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['station_type', 'is_active'], 'kds_stations_type_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kds_stations');
    }
};
