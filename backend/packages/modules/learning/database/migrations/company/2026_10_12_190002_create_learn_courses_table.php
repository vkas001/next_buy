<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A course in the training catalogue. `validity_months` drives certificate
 * expiry when an assessment pass auto-issues a certificate (null = no expiry).
 * `duration_hours` is a duration (whole hours), never money.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('learn_courses')) {
            return;
        }

        Schema::create('learn_courses', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('title');
            $table->string('category', 60)->nullable();
            $table->string('delivery_mode', 20)->default('online'); // online|classroom|blended|self_paced
            $table->unsignedInteger('duration_hours')->nullable();
            $table->unsignedSmallInteger('validity_months')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['category'], 'learn_courses_category_index');
            $table->index(['is_active'], 'learn_courses_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('learn_courses');
    }
};
