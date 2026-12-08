<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An assessment (quiz) attempt and its score. Recording a result >=
 * `passing_score` marks the attempt passed and auto-issues a certification
 * (LearningService), linked back through `certification_id`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('learn_assessments')) {
            return;
        }

        Schema::create('learn_assessments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('course_id')->nullable()->constrained('learn_courses')->nullOnDelete();
            $table->foreignId('enrollment_id')->nullable()->constrained('learn_enrollments')->nullOnDelete();
            $table->unsignedBigInteger('hrm_employee_id')->nullable();

            $table->string('title');
            $table->unsignedInteger('max_score')->default(100);
            $table->unsignedInteger('passing_score')->default(60);
            $table->unsignedInteger('score')->nullable();
            $table->unsignedSmallInteger('attempt_no')->default(1);
            $table->string('status', 20)->default('pending'); // pending|passed|failed
            $table->timestamp('taken_at')->nullable();
            $table->foreignId('certification_id')->nullable()->constrained('learn_certifications')->nullOnDelete();

            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['course_id', 'status'], 'learn_assessments_course_status_index');
            $table->index(['hrm_employee_id'], 'learn_assessments_employee_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('learn_assessments');
    }
};
