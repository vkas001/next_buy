<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Appraisal -> increment matrix (plan §16 H10): a score band
 * (`min_score`..`max_score`) mapped to the increment it earns, as either a
 * percentage and/or an integer minor-unit amount. Bands are company data
 * (configurable), never hard-coded law.
 *
 * Amounts are integer minor units (money skill); `increment_percent` is a
 * decimal rate. This table only describes the policy — applying an increment to
 * payroll is out of this module's scope.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('perf_increment_mappings', function (Blueprint $table): void {
            $table->id();

            $table->string('name');
            $table->decimal('min_score', 6, 2);
            $table->decimal('max_score', 6, 2);
            $table->decimal('increment_percent', 8, 2)->nullable();
            $table->bigInteger('increment_amount_minor')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['min_score', 'max_score'], 'perf_increment_mappings_band_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('perf_increment_mappings');
    }
};
