<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A period slot in a section's weekly timetable. UNIQUE(section_id,
 * day_of_week, period_no) so a section can never double-book a period.
 * `day_of_week` is 0 (Sunday) .. 6 (Saturday). `subject_id` is an in-module FK;
 * `teacher_employee_id` is a SOFT reference to hrm employees — never a
 * cross-module FK.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_timetable_slots')) {
            return;
        }

        Schema::create('school_timetable_slots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('section_id')->constrained('school_sections')->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week');
            $table->unsignedSmallInteger('period_no');
            $table->time('start_time');
            $table->time('end_time');
            $table->foreignId('subject_id')->nullable()->constrained('school_subjects')->nullOnDelete();
            $table->unsignedBigInteger('teacher_employee_id')->nullable();
            $table->string('room', 60)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(
                ['section_id', 'day_of_week', 'period_no'],
                'school_timetable_slots_section_day_period_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_timetable_slots');
    }
};
