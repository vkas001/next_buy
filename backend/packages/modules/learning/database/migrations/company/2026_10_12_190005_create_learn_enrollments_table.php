<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An employee's enrollment on a course, with progress and completion.
 *
 * `hrm_employee_id` is a nullable soft reference to the `hrm_employees` row
 * (no cross-module FK — HRM owns the employee; learning only links it).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('learn_enrollments')) {
            return;
        }

        Schema::create('learn_enrollments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('course_id')->constrained('learn_courses')->cascadeOnDelete();

            $table->unsignedBigInteger('hrm_employee_id')->nullable();
            $table->string('status', 20)->default('enrolled'); // enrolled|in_progress|completed|dropped
            $table->unsignedTinyInteger('progress_percent')->default(0);
            $table->date('enrolled_on')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();

            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['course_id', 'status'], 'learn_enrollments_course_status_index');
            $table->index(['hrm_employee_id'], 'learn_enrollments_employee_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('learn_enrollments');
    }
};
