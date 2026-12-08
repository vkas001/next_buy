<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A clinical encounter (OPD visit or IPD stay). `appointment_id` is a SOFT
 * reference to the shared appointments capability — never a cross-module FK.
 * `fee_minor` is stored as-is (integer minor units); nothing monetary is
 * computed here.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hosp_encounters')) {
            return;
        }

        Schema::create('hosp_encounters', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('patient_id')->constrained('hosp_patients')->cascadeOnDelete();
            $table->foreignId('practitioner_id')->nullable()->constrained('hosp_practitioners')->nullOnDelete();

            // Soft reference (no FK): shared appointments capability.
            $table->unsignedBigInteger('appointment_id')->nullable();

            $table->string('type', 10)->default('opd');
            $table->dateTime('encounter_at');
            $table->text('complaint')->nullable();
            $table->text('diagnosis')->nullable();
            $table->json('vitals')->nullable();
            $table->bigInteger('fee_minor')->nullable();
            $table->string('status', 10)->default('open');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['patient_id', 'status'], 'hosp_encounters_patient_status_index');
            $table->index(['practitioner_id', 'encounter_at'], 'hosp_encounters_practitioner_date_index');
            $table->index(['appointment_id'], 'hosp_encounters_appointment_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hosp_encounters');
    }
};
