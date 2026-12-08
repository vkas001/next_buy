<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A student. `party_profile_id` is a SOFT reference to the parties module (no
 * cross-module FK); the current class/section/roll is an enrollment shortcut
 * for the active academic year.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_students')) {
            return;
        }

        Schema::create('school_students', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('party_profile_id')->nullable();
            $table->string('admission_no', 60)->unique();
            $table->foreignId('class_id')->nullable()->constrained('school_classes')->nullOnDelete();
            $table->foreignId('section_id')->nullable()->constrained('school_sections')->nullOnDelete();
            $table->string('roll_no', 30)->nullable();
            $table->string('guardian_name')->nullable();
            $table->string('guardian_phone', 30)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['section_id', 'is_active'], 'school_students_section_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_students');
    }
};
