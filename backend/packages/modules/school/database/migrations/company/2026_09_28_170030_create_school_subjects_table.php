<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A subject catalogue row, year-independent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_subjects')) {
            return;
        }

        Schema::create('school_subjects', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code', 60)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_subjects');
    }
};
