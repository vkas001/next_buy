<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A job requisition (plan §16 H9) with an approval lifecycle:
 * draft -> pending_approval -> approved | rejected -> closed.
 *
 * `department_id` / `designation_id` / `employment_type_id` are nullable soft
 * references into the HRM master tables (no cross-module FK — HRM is a
 * dependency, not an owner of this table). No money columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rec_job_requisitions', function (Blueprint $table): void {
            $table->id();
            $table->string('requisition_no', 60)->unique();
            $table->string('title');

            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedBigInteger('designation_id')->nullable();
            $table->unsignedBigInteger('employment_type_id')->nullable();

            $table->unsignedInteger('position_count')->default(1);
            $table->string('location')->nullable();
            $table->text('description')->nullable();

            $table->string('status', 24)->default('draft'); // draft|pending_approval|approved|rejected|closed
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();

            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status'], 'rec_job_requisitions_status_index');
            $table->index(['department_id'], 'rec_job_requisitions_department_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rec_job_requisitions');
    }
};
