<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A single expense line on a claim. `amount_minor` is an integer in minor units;
 * the parent claim's `amount_minor` is the sum of its lines.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('exp_claim_lines')) {
            return;
        }

        Schema::create('exp_claim_lines', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('exp_claim_id')->constrained('exp_claims')->cascadeOnDelete();
            $table->string('description');
            $table->string('category', 60)->nullable();
            $table->bigInteger('amount_minor')->default(0);
            $table->date('expense_date')->nullable();
            $table->string('receipt')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exp_claim_lines');
    }
};
