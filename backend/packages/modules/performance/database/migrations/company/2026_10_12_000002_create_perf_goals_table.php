<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A goal / OKR / KPI (plan §16 H10). `employee_id` is a soft reference to
 * `hrm_employees` (no cross-module FK — HRM owns the employee). Progress is
 * DERIVED from target/actual (never stored) so it cannot drift.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('perf_goals', function (Blueprint $table): void {
            $table->id();

            $table->unsignedBigInteger('employee_id')->nullable(); // soft ref hrm_employees
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('type', 16)->default('kpi'); // okr|kpi
            $table->string('period', 32)->nullable(); // e.g. 2026-Q1 / FY2082-83

            $table->decimal('target_value', 19, 4)->default(0);
            $table->decimal('actual_value', 19, 4)->default(0);
            $table->string('unit', 24)->nullable();
            $table->decimal('weight', 8, 2)->nullable();

            $table->string('status', 16)->default('active'); // draft|active|completed|cancelled
            $table->date('due_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['employee_id', 'status'], 'perf_goals_employee_status_index');
            $table->index(['period'], 'perf_goals_period_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('perf_goals');
    }
};
