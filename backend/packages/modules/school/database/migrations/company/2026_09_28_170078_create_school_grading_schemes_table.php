<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A configurable grading scheme (company data). Seeded/edited by the school;
 * the Nepal scale is the default a school may clone, but nothing is hardcoded.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_grading_schemes')) {
            return;
        }

        Schema::create('school_grading_schemes', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code', 60)->unique();
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_grading_schemes');
    }
};
