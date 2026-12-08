<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A price plan for a room type, optionally bounded by a validity window.
 * `price_minor` is an integer-minor nightly rate.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hotel_rate_plans')) {
            return;
        }

        Schema::create('hotel_rate_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('room_type_id')->constrained('hotel_room_types')->cascadeOnDelete();
            $table->string('name');
            $table->bigInteger('price_minor')->default(0);
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['room_type_id'], 'hotel_rate_plans_type_index');
            $table->index(['is_active'], 'hotel_rate_plans_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_rate_plans');
    }
};
