<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A sellable room category. `base_rate_minor` is the default nightly rate in
 * integer minor units (paisa/cents) — never a float.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hotel_room_types')) {
            return;
        }

        Schema::create('hotel_room_types', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code', 60)->unique();
            $table->bigInteger('base_rate_minor')->default(0);
            $table->integer('capacity')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active'], 'hotel_room_types_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_room_types');
    }
};
