<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A dispensed drug line. `batch_id` is assigned by the FEFO allocator at
 * dispense time and is nullable while the dispense is a draft. `amount_minor`
 * and the parent `total_minor` are recomputed server-side.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pharm_dispense_lines')) {
            return;
        }

        Schema::create('pharm_dispense_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dispense_id')->constrained('pharm_dispenses')->cascadeOnDelete();
            $table->foreignId('drug_id')->constrained('pharm_drugs');
            $table->foreignId('batch_id')->nullable()->constrained('pharm_batches')->nullOnDelete();
            $table->decimal('quantity', 19, 3);
            $table->bigInteger('unit_price_minor')->default(0);
            $table->bigInteger('amount_minor')->default(0);
            $table->timestamps();

            $table->index('dispense_id', 'pharm_dispense_lines_dispense_index');
            $table->index(['drug_id', 'batch_id'], 'pharm_dispense_lines_drug_batch_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pharm_dispense_lines');
    }
};
