<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reusable blog/project categories (plan §4.2). Company-tier: isolation is by
 * database, so there is no tenant_id/company_id column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_categories', function (Blueprint $table) {
            $table->id();
            $table->string('content_type', 20);
            $table->string('name');
            $table->string('slug');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['content_type', 'slug']);
            $table->index(['content_type', 'is_active', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_categories');
    }
};
