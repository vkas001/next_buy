<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A lesson inside a course module. `content_type` decides where `content_url`
 * points (hosted file, external link, or an inline quiz).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('learn_lessons')) {
            return;
        }

        Schema::create('learn_lessons', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('module_id')->constrained('learn_course_modules')->cascadeOnDelete();

            $table->string('title');
            $table->string('content_type', 20)->default('text'); // text|video|pdf|external|quiz
            $table->string('content_url', 500)->nullable();
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);

            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['module_id', 'sort_order'], 'learn_lessons_module_order_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('learn_lessons');
    }
};
