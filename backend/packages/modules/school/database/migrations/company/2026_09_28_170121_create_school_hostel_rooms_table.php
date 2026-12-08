<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A room within a hostel. `occupied` is a server-maintained counter of active
 * allocations; UNIQUE(hostel_id, room_no) keeps room numbers unique per hostel.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_hostel_rooms')) {
            return;
        }

        Schema::create('school_hostel_rooms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hostel_id')->constrained('school_hostels')->cascadeOnDelete();
            $table->string('room_no', 60);
            $table->unsignedSmallInteger('capacity');
            $table->unsignedSmallInteger('occupied')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['hostel_id', 'room_no'], 'school_hostel_rooms_hostel_room_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_hostel_rooms');
    }
};
