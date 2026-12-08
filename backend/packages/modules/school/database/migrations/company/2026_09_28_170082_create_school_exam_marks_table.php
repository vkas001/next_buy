<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A student's mark in one exam subject. UNIQUE (exam_subject_id, student_id)
 * makes recording idempotent; `is_absent` records a non-sat exam without a mark.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_exam_marks')) {
            return;
        }

        Schema::create('school_exam_marks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exam_subject_id')->constrained('school_exam_subjects')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('school_students')->cascadeOnDelete();
            $table->decimal('marks', 8, 2)->nullable();
            $table->boolean('is_absent')->default(false);
            $table->string('remarks')->nullable();
            $table->unsignedBigInteger('entered_by')->nullable();
            $table->timestamps();

            $table->unique(['exam_subject_id', 'student_id'], 'school_exam_marks_unique');
            $table->index(['student_id'], 'school_exam_marks_student_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_exam_marks');
    }
};
