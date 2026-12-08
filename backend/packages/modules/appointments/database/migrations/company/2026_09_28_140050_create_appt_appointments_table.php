<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The booking. Party and vertical subject are SOFT references (no cross-module
 * FK); `appointment_no` is gapless via masters numbering. Money columns are
 * reservation metadata only — real money posts through documents.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('appt_appointments')) {
            return;
        }

        Schema::create('appt_appointments', function (Blueprint $table): void {
            $table->id();
            $table->string('appointment_no', 60)->unique();

            // Soft references (no FK): party profile (D6/D7) + vertical subject.
            $table->unsignedBigInteger('party_profile_id')->nullable();
            $table->string('subject_type', 80)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();

            $table->foreignId('department_id')->nullable()->constrained('appt_departments')->nullOnDelete();
            $table->foreignId('resource_id')->nullable()->constrained('appt_resources')->nullOnDelete();
            $table->foreignId('slot_id')->nullable()->constrained('appt_slots')->nullOnDelete();
            $table->foreignId('visit_type_id')->nullable()->constrained('appt_visit_types')->nullOnDelete();

            $table->date('appointment_date');
            $table->time('start_time');
            $table->time('end_time')->nullable();

            $table->string('status', 20)->default('scheduled');
            $table->string('payment_status', 20)->default('unpaid');
            $table->string('source', 20)->default('desk');

            $table->boolean('is_revisit')->default(false);
            $table->boolean('allow_overbook')->default(false);

            $table->bigInteger('fee_minor')->nullable();
            $table->bigInteger('discount_minor')->nullable();
            $table->bigInteger('paid_minor')->nullable();

            $table->text('complaint')->nullable();
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable();
            $table->string('cancelled_reason')->nullable();

            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();

            $table->string('client_uuid', 80)->nullable()->unique();
            $table->unsignedBigInteger('created_by')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['appointment_date', 'status'], 'appt_appointments_date_status_index');
            $table->index(['resource_id', 'appointment_date'], 'appt_appointments_resource_date_index');
            $table->index(['party_profile_id'], 'appt_appointments_party_index');
            $table->index(['subject_type', 'subject_id'], 'appt_appointments_subject_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appt_appointments');
    }
};
