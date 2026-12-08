<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An in-patient admission. `practitioner_id`/`encounter_id` are soft refs;
 * `daily_rate_minor` snapshots the bed rate at admission.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hosp_admissions')) {
            return;
        }

        Schema::create('hosp_admissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('patient_id')->constrained('hosp_patients')->cascadeOnDelete();
            $table->foreignId('bed_id')->nullable()->constrained('hosp_beds')->nullOnDelete();
            $table->unsignedBigInteger('practitioner_id')->nullable();
            $table->unsignedBigInteger('encounter_id')->nullable();
            $table->dateTime('admitted_at');
            $table->dateTime('discharged_at')->nullable();
            $table->string('status', 20)->default('admitted'); // admitted|discharged|cancelled
            $table->string('diagnosis')->nullable();
            $table->text('notes')->nullable();
            $table->bigInteger('daily_rate_minor')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['patient_id', 'status'], 'hosp_admissions_patient_status_index');
            $table->index(['bed_id', 'status'], 'hosp_admissions_bed_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hosp_admissions');
    }
};
