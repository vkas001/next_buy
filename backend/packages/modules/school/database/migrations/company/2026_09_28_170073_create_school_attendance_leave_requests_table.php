<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A leave/excuse request for a student over a date range. Status is
 * `pending → approved|rejected`; when an approval chain is configured the
 * request only flips to approved once every level has passed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_attendance_leave_requests')) {
            return;
        }

        Schema::create('school_attendance_leave_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('school_students')->cascadeOnDelete();
            $table->date('from_date');
            $table->date('to_date');
            $table->string('reason')->nullable();
            $table->string('status', 20)->default('pending');
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'status'], 'school_attendance_leave_requests_student_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_attendance_leave_requests');
    }
};
