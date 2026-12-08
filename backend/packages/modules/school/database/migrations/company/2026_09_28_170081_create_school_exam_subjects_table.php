<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A subject sat in an examination, with its marking scheme. UNIQUE
 * (examination_id, subject_id) keeps one scheme per subject per exam.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_exam_subjects')) {
            return;
        }

        Schema::create('school_exam_subjects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('examination_id')->constrained('school_examinations')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('school_subjects')->cascadeOnDelete();
            $table->decimal('max_marks', 8, 2)->default(100);
            $table->decimal('pass_marks', 8, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['examination_id', 'subject_id'], 'school_exam_subjects_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_exam_subjects');
    }
};
