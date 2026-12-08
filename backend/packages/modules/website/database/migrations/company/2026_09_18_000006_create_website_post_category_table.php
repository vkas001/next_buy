<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Post <-> category pivot (plan §4.7).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_post_category', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained('website_posts')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('website_categories')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['post_id', 'category_id']);
            $table->index('category_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_post_category');
    }
};
