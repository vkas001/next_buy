<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The school year. AD dates are stored (start_date/end_date); it is distinct
 * from the accounting fiscal year and may be activated/deactivated.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_academic_years')) {
            return;
        }

        Schema::create('school_academic_years', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('is_active')->default(false);
            $table->timestamps();

            $table->index(['is_active'], 'school_academic_years_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_academic_years');
    }
};
