<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Controls which modules are available for which industry category
     * (company_categories.key). Modules with NO row here are universal —
     * available for every category.
     */
    public function up(): void
    {
        Schema::create('module_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('app_module_id')->constrained('app_modules')->cascadeOnDelete();
            $table->string('category_key')->index();       // company_categories.key (e.g. "hospital")
            $table->boolean('default_in_category')->default(false);
            $table->timestamps();

            $table->unique(['app_module_id', 'category_key']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('module_categories');
    }
};
