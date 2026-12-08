<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prescription lines attached to an encounter. Deleting the encounter cascades
 * its prescriptions (they have no meaning without the encounter).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hosp_prescriptions')) {
            return;
        }

        Schema::create('hosp_prescriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('encounter_id')->constrained('hosp_encounters')->cascadeOnDelete();
            $table->string('drug_name');
            $table->string('dosage')->nullable();
            $table->string('frequency')->nullable();
            $table->string('duration')->nullable();
            $table->text('instructions')->nullable();
            $table->timestamps();

            $table->index(['encounter_id'], 'hosp_prescriptions_encounter_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hosp_prescriptions');
    }
};
