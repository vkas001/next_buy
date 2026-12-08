<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An examination (term/unit test). Marks are academic numbers (decimal), not
 * money.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_examinations')) {
            return;
        }

        Schema::create('school_examinations', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code', 60)->unique();
            $table->string('term', 40)->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->foreignId('grading_scheme_id')->nullable()->constrained('school_grading_schemes')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_examinations');
    }
};
