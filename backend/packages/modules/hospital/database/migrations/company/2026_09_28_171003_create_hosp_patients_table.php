<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hospital patient registry. `party_profile_id` is a SOFT reference to the
 * core party profile (D6/D7) — the party holds canonical demographics; this
 * row carries the hospital-local clinical identifiers.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hosp_patients')) {
            return;
        }

        Schema::create('hosp_patients', function (Blueprint $table): void {
            $table->id();

            // Soft reference (no FK): core party profile.
            $table->unsignedBigInteger('party_profile_id')->nullable();

            $table->string('patient_no', 60)->unique();
            $table->date('dob')->nullable();
            $table->string('gender', 20)->nullable();
            $table->string('blood_group', 20)->nullable();
            $table->string('emergency_contact')->nullable();
            $table->text('allergies')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['party_profile_id'], 'hosp_patients_party_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hosp_patients');
    }
};
