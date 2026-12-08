<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Laboratory test catalogue. `price_minor` is a signed integer in minor units;
 * `reference_range` is free text for v1.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hosp_lab_tests')) {
            return;
        }

        Schema::create('hosp_lab_tests', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code', 60)->unique();
            $table->string('category', 80)->nullable();
            $table->string('specimen', 80)->nullable();
            $table->string('unit', 40)->nullable();
            $table->string('reference_range')->nullable();
            $table->bigInteger('price_minor')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['category', 'is_active'], 'hosp_lab_tests_category_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hosp_lab_tests');
    }
};
