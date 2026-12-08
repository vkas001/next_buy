<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Report tree catalog (central). Each row is a report node for a company
 * category (`company_categories.key`) or `*` (universal). The reports module
 * resolves the tree for the active company's category from this catalog, so a
 * new vertical's reports are data, not code.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('report_definitions')) {
            return;
        }

        Schema::create('report_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('category_key', 100);   // company_categories.key, or '*' (universal)
            $table->string('key', 100);             // stable report key
            $table->string('label');
            $table->string('section', 60)->default('general');
            $table->string('component_name')->nullable(); // frontend window component
            $table->string('icon', 60)->nullable();
            $table->string('permission', 120)->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['category_key', 'key'], 'report_definitions_category_key_unique');
            $table->index(['category_key', 'is_active', 'sort_order'], 'report_definitions_category_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_definitions');
    }
};
