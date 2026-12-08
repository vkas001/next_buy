<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A submitted (or drafted) appraisal review (plan §16 H10): the score plus
 * comments for one reviewer/review_type against a reviewee, optionally tied to
 * a cycle participant.
 *
 * `increment_percent` / `increment_amount_minor` are a DATA-RECORD snapshot of
 * the increment recommendation resolved from the appraisal->increment matrix.
 * They are informational only: this module never moves money and never touches
 * payroll (money is integer minor units).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('perf_reviews', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('cycle_id')->nullable()->constrained('perf_review_cycles')->nullOnDelete();
            $table->foreignId('participant_id')->nullable()->constrained('perf_review_cycle_participants')->nullOnDelete();

            $table->unsignedBigInteger('employee_id'); // reviewee (soft ref hrm_employees)
            $table->unsignedBigInteger('reviewer_employee_id')->nullable(); // soft ref hrm_employees
            $table->string('review_type', 16)->default('manager'); // self|manager|peer|upward

            $table->decimal('score', 6, 2)->nullable();
            $table->text('comments')->nullable();
            $table->text('strengths')->nullable();
            $table->text('improvements')->nullable();

            $table->decimal('increment_percent', 8, 2)->nullable();
            $table->bigInteger('increment_amount_minor')->nullable();

            $table->string('status', 16)->default('draft'); // draft|submitted|acknowledged
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['employee_id', 'status'], 'perf_reviews_employee_status_index');
            $table->index(['cycle_id'], 'perf_reviews_cycle_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('perf_reviews');
    }
};
