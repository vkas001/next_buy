<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Employee x skill x level matrix row: what an employee can do and at what
 * proficiency. `hrm_employee_id` is a soft reference (no cross-module FK).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('learn_skill_matrix')) {
            return;
        }

        Schema::create('learn_skill_matrix', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('hrm_employee_id');

            $table->string('skill', 120);
            $table->unsignedTinyInteger('level')->default(1); // 1..5 proficiency
            $table->date('assessed_on')->nullable();
            $table->text('notes')->nullable();

            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['hrm_employee_id', 'skill'], 'learn_skill_matrix_employee_skill_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('learn_skill_matrix');
    }
};
