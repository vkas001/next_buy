<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-student, per-day attendance. UNIQUE(student_id, date) makes the record
 * idempotent — a re-mark updates the existing row rather than duplicating it.
 * `entered_by` is a SOFT reference to the tenant users table (no FK).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_attendance')) {
            return;
        }

        Schema::create('school_attendance', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('school_students')->cascadeOnDelete();
            $table->foreignId('section_id')->nullable()->constrained('school_sections')->nullOnDelete();
            $table->date('date');
            $table->string('status', 20)->default('present');
            $table->string('remarks')->nullable();
            $table->unsignedBigInteger('entered_by')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'date'], 'school_attendance_student_date_unique');
            $table->index(['section_id', 'date'], 'school_attendance_section_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_attendance');
    }
};
