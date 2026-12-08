<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The subjects offered by a section (an elective flag is implicit through the
 * row's presence). `teacher_employee_id` is a SOFT reference to hrm employees —
 * never a cross-module FK.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_section_subjects')) {
            return;
        }

        Schema::create('school_section_subjects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('section_id')->constrained('school_sections')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('school_subjects')->cascadeOnDelete();
            $table->unsignedBigInteger('teacher_employee_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['section_id', 'subject_id'], 'school_section_subjects_section_subject_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_section_subjects');
    }
};
