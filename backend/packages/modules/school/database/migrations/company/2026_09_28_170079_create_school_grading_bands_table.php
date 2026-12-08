<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A grade band within a scheme: percentage [min_percent, max_percent] maps to a
 * letter, optional GPA and remark. Resolution picks the band whose range
 * contains the percentage; a percentage outside every band is ungraded (NG).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_grading_bands')) {
            return;
        }

        Schema::create('school_grading_bands', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('grading_scheme_id')->constrained('school_grading_schemes')->cascadeOnDelete();
            $table->decimal('min_percent', 5, 2);
            $table->decimal('max_percent', 5, 2);
            $table->decimal('gpa', 4, 2)->nullable();
            $table->string('letter', 10);
            $table->string('remark')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->index(['grading_scheme_id', 'min_percent'], 'school_grading_bands_scheme_min_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_grading_bands');
    }
};
