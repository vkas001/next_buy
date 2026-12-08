<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Continuous feedback / 1-on-1 notes and Performance Improvement Plans
 * (plan §16 H10). A row is a PIP when `is_pip` is true, with its own lifecycle
 * in `pip_status` (`active -> completed|extended -> closed`).
 *
 * `employee_id` / `author_employee_id` are soft references to `hrm_employees`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('perf_feedback', function (Blueprint $table): void {
            $table->id();

            $table->unsignedBigInteger('employee_id'); // subject (soft ref hrm_employees)
            $table->unsignedBigInteger('author_employee_id')->nullable(); // soft ref hrm_employees
            $table->string('type', 16)->default('feedback'); // feedback|one_on_one|pip

            $table->text('content');
            $table->unsignedTinyInteger('rating')->nullable(); // 1..5

            $table->boolean('is_pip')->default(false);
            $table->string('pip_status', 16)->nullable(); // active|completed|extended|closed
            $table->date('pip_due_on')->nullable();

            $table->date('occurred_on')->nullable();
            $table->boolean('is_private')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['employee_id', 'type'], 'perf_feedback_employee_type_index');
            $table->index(['is_pip', 'pip_status'], 'perf_feedback_pip_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('perf_feedback');
    }
};
