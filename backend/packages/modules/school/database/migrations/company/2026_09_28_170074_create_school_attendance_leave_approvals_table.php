<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One ordered step of a leave request's approval chain (level 1, 2, …). The
 * request is approved only when every level is approved; any rejection settles
 * the request as rejected. `approver_employee_id` is a soft hrm reference.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_attendance_leave_approvals')) {
            return;
        }

        Schema::create('school_attendance_leave_approvals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('leave_request_id')->constrained('school_attendance_leave_requests')->cascadeOnDelete();
            $table->unsignedInteger('level');
            $table->unsignedBigInteger('approver_employee_id')->nullable();
            $table->string('status', 20)->default('pending');
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['leave_request_id', 'level'], 'school_attendance_leave_approvals_request_level_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_attendance_leave_approvals');
    }
};
