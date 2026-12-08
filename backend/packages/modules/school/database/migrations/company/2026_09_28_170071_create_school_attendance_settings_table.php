<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Company-wide student attendance policy (singleton row). Drives the status a
 * punch/present-minutes combo maps to (present · late · half_day · absent) and
 * the period→daily rollup fraction. Values are validated at the API edge.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_attendance_settings')) {
            return;
        }

        Schema::create('school_attendance_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('mode', 20)->default('daily');
            $table->unsignedInteger('grace_minutes')->default(0);
            $table->unsignedInteger('late_after_minutes')->default(10);
            $table->unsignedInteger('half_day_below_minutes')->default(120);
            $table->unsignedInteger('min_present_minutes')->default(240);
            $table->boolean('count_late_as_present')->default(true);
            $table->decimal('period_present_fraction', 4, 2)->default(0.50);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_attendance_settings');
    }
};
