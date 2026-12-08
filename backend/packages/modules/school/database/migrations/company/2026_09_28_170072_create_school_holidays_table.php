<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The vertical's single holiday / working-day calendar (AD stored, optional BS
 * companion). A `date` is unique; `is_working_day` lets a school mark a
 * compensatory working day that would otherwise be a weekly off. Attendance
 * derivation never marks a student absent on a non-working day.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_holidays')) {
            return;
        }

        Schema::create('school_holidays', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_year_id')->nullable()->constrained('school_academic_years')->nullOnDelete();
            $table->string('name');
            $table->date('date');
            $table->string('date_bs', 20)->nullable();
            $table->boolean('is_working_day')->default(false);
            $table->timestamps();

            $table->unique(['date'], 'school_holidays_date_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_holidays');
    }
};
