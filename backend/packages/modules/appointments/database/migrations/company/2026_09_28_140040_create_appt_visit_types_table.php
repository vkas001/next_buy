<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Booking types (consultation / reservation / session / slot). `duration_minutes`
 * derives an end time when the request omits one.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('appt_visit_types')) {
            return;
        }

        Schema::create('appt_visit_types', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug', 60)->unique();
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->string('color', 30)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appt_visit_types');
    }
};
