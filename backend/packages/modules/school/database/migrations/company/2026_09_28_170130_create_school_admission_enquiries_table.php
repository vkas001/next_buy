<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admissions funnel — step 1: an enquiry (walk-in/phone/website/referral).
 * `status` is new → contacted → visited → converted|closed; `assigned_employee_id`
 * is a soft hrm reference for follow-up ownership.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_admission_enquiries')) {
            return;
        }

        Schema::create('school_admission_enquiries', function (Blueprint $table): void {
            $table->id();
            $table->string('person_name');
            $table->string('guardian_name')->nullable();
            $table->string('phone', 30);
            $table->string('email')->nullable();
            $table->string('source', 20)->default('walk_in');
            $table->string('status', 20)->default('new');
            $table->string('notes')->nullable();
            $table->unsignedBigInteger('assigned_employee_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['status'], 'school_admission_enquiries_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_admission_enquiries');
    }
};
