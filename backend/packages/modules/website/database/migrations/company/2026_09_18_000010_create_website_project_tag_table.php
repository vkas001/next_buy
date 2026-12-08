<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Project <-> tag pivot (plan §4.7).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_project_tag', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('website_projects')->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('website_tags')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'tag_id']);
            $table->index('tag_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_project_tag');
    }
};
