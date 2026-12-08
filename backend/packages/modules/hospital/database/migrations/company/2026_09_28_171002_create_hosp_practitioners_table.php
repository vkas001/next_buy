<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Practitioners (doctors / consultants). `employee_id` is a SOFT reference to
 * an hrm employee — never a cross-module foreign key.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hosp_practitioners')) {
            return;
        }

        Schema::create('hosp_practitioners', function (Blueprint $table): void {
            $table->id();

            // Soft references (no FK): hrm employee.
            $table->unsignedBigInteger('employee_id')->nullable();

            $table->string('name');
            $table->string('specialty')->nullable();
            $table->string('qualification')->nullable();
            $table->string('nmc_no', 60)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['employee_id'], 'hosp_practitioners_employee_index');
            $table->index(['specialty', 'is_active'], 'hosp_practitioners_specialty_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hosp_practitioners');
    }
};
