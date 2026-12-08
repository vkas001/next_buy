<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A student's enrollment for one academic year (the year-to-year progression
 * unit). `UNIQUE(student_id, academic_year_id)` keeps one enrollment per year;
 * the section+year+roll triple is unique when all three are present
 * (nullable-safe: a null roll_no never collides). `status` is
 * active → promoted|transferred|graduated|left. The school_students.class_id /
 * section_id / roll_no columns remain the active-year shortcut.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_student_enrollments')) {
            return;
        }

        Schema::create('school_student_enrollments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('school_students')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('school_academic_years')->cascadeOnDelete();
            $table->foreignId('section_id')->nullable()->constrained('school_sections')->nullOnDelete();
            $table->string('roll_no', 30)->nullable();
            $table->string('status', 20)->default('active');
            $table->date('joined_on')->nullable();
            $table->date('left_on')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'academic_year_id'], 'school_student_enrollments_student_year_unique');
            $table->unique(['section_id', 'academic_year_id', 'roll_no'], 'school_student_enrollments_section_year_roll_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_student_enrollments');
    }
};
