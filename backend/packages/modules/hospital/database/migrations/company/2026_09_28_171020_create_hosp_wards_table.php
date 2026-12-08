<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A ward (a group of beds) for in-patient admission.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hosp_wards')) {
            return;
        }

        Schema::create('hosp_wards', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code', 60)->unique();
            $table->string('floor', 40)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hosp_wards');
    }
};
