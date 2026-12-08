<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A dispensing record. `patient_party_profile_id` is a soft reference to a
 * party profile (no cross-module FK). `total_minor` is always recomputed
 * server-side from the lines.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pharm_dispenses')) {
            return;
        }

        Schema::create('pharm_dispenses', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('patient_party_profile_id')->nullable();
            $table->string('dispense_no', 60)->unique();
            $table->timestamp('dispensed_at')->nullable();
            $table->enum('status', ['draft', 'dispensed', 'returned'])->default('draft');
            $table->bigInteger('total_minor')->default(0);
            $table->timestamps();

            $table->index('patient_party_profile_id', 'pharm_dispenses_patient_index');
            $table->index(['status', 'dispensed_at'], 'pharm_dispenses_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pharm_dispenses');
    }
};
