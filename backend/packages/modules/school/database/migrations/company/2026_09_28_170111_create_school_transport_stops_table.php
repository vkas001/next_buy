<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An ordered stop on a transport route. `sequence` is the stop order within
 * the route (1-based).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_transport_stops')) {
            return;
        }

        Schema::create('school_transport_stops', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('route_id')->constrained('school_transport_routes')->cascadeOnDelete();
            $table->string('name');
            $table->unsignedSmallInteger('sequence');
            $table->time('pickup_time')->nullable();
            $table->time('drop_time')->nullable();
            $table->timestamps();

            $table->index(['route_id', 'sequence'], 'school_transport_stops_route_sequence_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_transport_stops');
    }
};
