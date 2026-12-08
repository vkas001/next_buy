<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hospital visit types (consultation, follow-up, procedure, …). `fee_minor`
 * is the default fee in integer minor units; it is only ever stored, never
 * recomputed server-side here.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hosp_visit_types')) {
            return;
        }

        Schema::create('hosp_visit_types', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug', 60)->unique();
            $table->bigInteger('fee_minor')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hosp_visit_types');
    }
};
