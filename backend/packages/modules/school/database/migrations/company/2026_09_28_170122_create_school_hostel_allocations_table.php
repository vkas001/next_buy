<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A student's stay in a hostel room. The active row (vacated_on is null) holds
 * the bed; allocating increments the room's `occupied` and vacating releases it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_hostel_allocations')) {
            return;
        }

        Schema::create('school_hostel_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('school_students')->cascadeOnDelete();
            $table->foreignId('room_id')->constrained('school_hostel_rooms')->cascadeOnDelete();
            $table->date('allocated_on');
            $table->date('vacated_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['room_id', 'is_active'], 'school_hostel_allocations_room_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_hostel_allocations');
    }
};
