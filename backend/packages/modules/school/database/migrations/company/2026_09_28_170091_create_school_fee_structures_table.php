<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A fee structure: a named bundle of fee-head amounts for a class/year.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_fee_structures')) {
            return;
        }

        Schema::create('school_fee_structures', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->foreignId('academic_year_id')->nullable()->constrained('school_academic_years')->nullOnDelete();
            $table->foreignId('class_id')->nullable()->constrained('school_classes')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_fee_structures');
    }
};
