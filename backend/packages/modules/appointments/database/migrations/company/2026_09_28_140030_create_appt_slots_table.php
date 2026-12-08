<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Availability templates (weekly day-of-week windows) for a resource and/or a
 * department. A slot caps how many bookings a window accepts.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('appt_slots')) {
            return;
        }

        Schema::create('appt_slots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('resource_id')->nullable()->constrained('appt_resources')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('appt_departments')->nullOnDelete();
            $table->unsignedTinyInteger('day_of_week'); // 0 (Sun) .. 6 (Sat)
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedInteger('capacity')->default(1);
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['resource_id', 'day_of_week', 'is_active'], 'appt_slots_resource_day_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appt_slots');
    }
};
