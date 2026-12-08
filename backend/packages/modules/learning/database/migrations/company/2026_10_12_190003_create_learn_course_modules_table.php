<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A curriculum section within a course; lessons hang off it. `sort_order`
 * carries the authored order so listings come back in curriculum order.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('learn_course_modules')) {
            return;
        }

        Schema::create('learn_course_modules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('course_id')->constrained('learn_courses')->cascadeOnDelete();

            $table->string('title');
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);

            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['course_id', 'sort_order'], 'learn_course_modules_course_order_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('learn_course_modules');
    }
};
