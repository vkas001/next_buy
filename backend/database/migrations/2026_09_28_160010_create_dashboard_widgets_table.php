<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dashboard widget catalog (central). Drives which widgets the Home/Dashboard
 * shows per company category — universal `*` plus category-specific rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('dashboard_widgets')) {
            return;
        }

        Schema::create('dashboard_widgets', function (Blueprint $table) {
            $table->id();
            $table->string('category_key', 100);   // company_categories.key, or '*' (universal)
            $table->string('key', 120);             // stable widget key
            $table->string('label');
            $table->string('variant', 40)->nullable();
            $table->string('size', 20)->default('standard');
            $table->json('workspaces')->nullable(); // e.g. ["company"] / ["tenant","company"]
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['category_key', 'key'], 'dashboard_widgets_category_key_unique');
            $table->index(['category_key', 'is_active', 'sort_order'], 'dashboard_widgets_category_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboard_widgets');
    }
};
