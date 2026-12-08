<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A lab order for a patient. `order_no` is gapless via masters numbering;
 * `encounter_id` is a soft reference (no cross-module FK).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hosp_lab_orders')) {
            return;
        }

        Schema::create('hosp_lab_orders', function (Blueprint $table): void {
            $table->id();
            $table->string('order_no', 60)->unique();
            $table->foreignId('patient_id')->constrained('hosp_patients')->cascadeOnDelete();
            $table->unsignedBigInteger('encounter_id')->nullable();
            $table->dateTime('ordered_at');
            $table->string('status', 20)->default('ordered'); // draft|ordered|in_progress|completed|cancelled
            $table->text('notes')->nullable();
            $table->bigInteger('total_minor')->default(0);
            $table->unsignedBigInteger('ordered_by')->nullable();
            $table->timestamps();

            $table->index(['patient_id', 'status'], 'hosp_lab_orders_patient_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hosp_lab_orders');
    }
};
