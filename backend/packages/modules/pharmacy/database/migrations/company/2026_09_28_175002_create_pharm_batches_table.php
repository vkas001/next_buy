<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Batch/expiry stock for a drug. Money is stored as signed integer minor units;
 * quantities are decimal(19,3). FEFO reads are ordered by `expiry_date`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pharm_batches')) {
            return;
        }

        Schema::create('pharm_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('drug_id')->constrained('pharm_drugs')->cascadeOnDelete();
            $table->string('batch_no', 100);
            $table->date('expiry_date');
            $table->decimal('quantity_received', 19, 3);
            $table->decimal('quantity_on_hand', 19, 3);
            $table->bigInteger('cost_minor')->default(0);
            $table->bigInteger('mrp_minor')->default(0);
            $table->enum('status', ['active', 'expired', 'depleted'])->default('active');
            $table->timestamps();

            $table->unique(['drug_id', 'batch_no'], 'pharm_batches_drug_batch_unique');
            $table->index(['drug_id', 'status', 'expiry_date'], 'pharm_batches_fefo_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pharm_batches');
    }
};
