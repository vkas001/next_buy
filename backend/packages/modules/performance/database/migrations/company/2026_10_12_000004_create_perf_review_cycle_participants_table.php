<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A participant in a review cycle (plan §16 H10): the reviewee
 * (`employee_id`) plus the reviewer and the review type
 * (`self|manager|peer|upward`). One row per reviewer relationship — a 360
 * cycle has several `peer` rows per reviewee.
 *
 * Both employee columns are soft references to `hrm_employees` (no FK).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('perf_review_cycle_participants', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('cycle_id')->constrained('perf_review_cycles')->cascadeOnDelete();
            $table->unsignedBigInteger('employee_id'); // reviewee (soft ref hrm_employees)
            $table->unsignedBigInteger('reviewer_employee_id')->nullable(); // soft ref hrm_employees
            $table->string('review_type', 16)->default('manager'); // self|manager|peer|upward
            $table->string('status', 16)->default('pending'); // pending|submitted|completed
            $table->timestamps();

            $table->unique(
                ['cycle_id', 'employee_id', 'reviewer_employee_id', 'review_type'],
                'perf_participants_unique'
            );
            $table->index(['cycle_id', 'employee_id'], 'perf_participants_cycle_employee_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('perf_review_cycle_participants');
    }
};
