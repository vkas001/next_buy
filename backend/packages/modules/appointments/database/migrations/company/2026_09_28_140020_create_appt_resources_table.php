<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bookable resources — one generic catalog; `resource_type` names the
 * vertical's noun (doctor, room, table, court, station, chair, consultant).
 * `capacity` > 1 allows N concurrent bookings (e.g. a shared table pool).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('appt_resources')) {
            return;
        }

        Schema::create('appt_resources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('department_id')->nullable()->constrained('appt_departments')->nullOnDelete();
            $table->string('resource_type', 40)->default('other');
            $table->string('code', 60)->unique();
            $table->string('name');
            $table->unsignedInteger('capacity')->default(1);
            $table->string('color', 30)->nullable();
            $table->json('attributes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['resource_type', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appt_resources');
    }
};
