<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admissions funnel — step 2: an application (optionally from an enquiry).
 * `applicant_no` is a company-wide unique number; `status` is
 * applied → screened → interviewed → offered → admitted, with
 * rejected|withdrawn terminal. `student_id` links the created student on admit
 * (nullable-unique: at most one application per student).
 *
 * Skeleton only: the atomic admit conversion (student + enrollment + roll +
 * fee account) is deferred — this slice ships the funnel records and statuses.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_admission_applications')) {
            return;
        }

        Schema::create('school_admission_applications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('enquiry_id')->nullable()->constrained('school_admission_enquiries')->nullOnDelete();
            $table->string('applicant_no', 60)->unique();
            $table->string('person_name');
            $table->string('guardian_name')->nullable();
            $table->string('guardian_phone', 30)->nullable();
            $table->foreignId('class_id')->nullable()->constrained('school_classes')->nullOnDelete();
            $table->string('status', 20)->default('applied');
            $table->date('applied_on')->nullable();
            $table->foreignId('student_id')->nullable()->constrained('school_students')->nullOnDelete();
            $table->string('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['student_id'], 'school_admission_applications_student_unique');
            $table->index(['status', 'class_id'], 'school_admission_applications_status_class_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_admission_applications');
    }
};
