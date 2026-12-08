<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central canonical company-type catalog (platform-defined). Tenant
 * `company_categories` remain the per-tenant effective/override catalog; the
 * type→module bundle lives in `module_categories`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_types', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();          // e.g. "school", "hospital"
            $table->string('display_name');
            $table->string('description')->nullable();
            $table->json('vocabulary')->nullable();   // canonical label overrides
            $table->unsignedInteger('bundle_version')->default(1);
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_types');
    }
};
