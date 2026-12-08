<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An applicant and their pipeline position (plan §16 H9):
 * applied -> screened -> interview -> offer -> hired, plus the terminal
 * `rejected` / `withdrawn` stages. `stage_sort` carries the Kanban column
 * order so listings come back in pipeline order.
 *
 * `hrm_employee_id` is a nullable soft reference to the `hrm_employees` row a
 * hired applicant is converted into (no cross-module FK — the HRM employee is
 * created by HRM; recruitment only links it).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rec_applicants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('requisition_id')->nullable()->constrained('rec_job_requisitions')->nullOnDelete();
            $table->foreignId('posting_id')->nullable()->constrained('rec_job_postings')->nullOnDelete();

            $table->string('first_name');
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('resume_url', 500)->nullable();
            $table->string('source', 60)->nullable();

            $table->string('stage', 24)->default('applied');
            $table->unsignedSmallInteger('stage_sort')->default(1);

            $table->unsignedBigInteger('hrm_employee_id')->nullable();
            $table->timestamp('hired_at')->nullable();
            $table->text('notes')->nullable();

            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['stage', 'stage_sort'], 'rec_applicants_stage_index');
            $table->index(['requisition_id'], 'rec_applicants_requisition_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rec_applicants');
    }
};
