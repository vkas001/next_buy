<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The operational unit students are enrolled into. `class_id` is an
 * intra-package FK (school_classes); students, section-subjects and attendance
 * hang off a section.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_sections')) {
            return;
        }

        Schema::create('school_sections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('capacity')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['class_id', 'name'], 'school_sections_class_name_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_sections');
    }
};
