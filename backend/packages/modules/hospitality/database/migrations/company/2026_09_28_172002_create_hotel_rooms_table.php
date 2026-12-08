<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A physical room. `status` is the housekeeping/occupancy state; deletion of
 * the owning room type cascades only on a hard delete (catalogs soft-delete).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hotel_rooms')) {
            return;
        }

        Schema::create('hotel_rooms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('room_type_id')->constrained('hotel_room_types')->cascadeOnDelete();
            $table->string('number', 30)->unique();
            $table->string('floor', 30)->nullable();
            $table->string('status', 20)->default('available');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['room_type_id'], 'hotel_rooms_type_index');
            $table->index(['status'], 'hotel_rooms_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_rooms');
    }
};
