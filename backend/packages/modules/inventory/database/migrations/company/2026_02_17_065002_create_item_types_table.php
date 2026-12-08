<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('item_types', function (Blueprint $table) {
            $table->id();

            // Basic Info
            $table->string('name');              // "Simple", "Variable", "Bundle", "Digital"
            $table->string('slug');    // "simple", "variable", "bundle", "digital"
            $table->string('code', 50); // "SIMPLE", "VARIABLE", "BUNDLE", "DIGITAL"
            $table->text('description')->nullable();

            // Behavior Configuration
            $table->boolean('has_variants')->default(false);      // Can this type have variants?
            $table->boolean('has_attributes')->default(false);    // Can it have attributes?
            $table->boolean('track_inventory')->default(true);    // Track stock by default?
            $table->boolean('has_serial_numbers')->default(false); // Track serial numbers?
            $table->boolean('has_expiry')->default(false);         // Has expiry dates?
            $table->boolean('has_batches')->default(false);        // Batch/lot tracked?
            $table->boolean('is_physical')->default(true);         // Physical or digital?

            // Pricing Behavior
            $table->enum('pricing_type', [
                'simple',      // Single price
                'tiered',      // Volume pricing
                'dynamic',      // Dynamic pricing
            ])->default('simple');

            // UI/Display Configuration
            $table->string('icon')->nullable();                    // Font awesome icon
            $table->string('color', 20)->nullable();               // Color code for badge
            $table->string('default_view')->default('grid');       // grid/list

            // Workflow
            $table->boolean('requires_approval')->default(false);
            $table->boolean('requires_quality_check')->default(false);

            // Status
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);

            $table->timestamps();
            $table->softDeletes();

            $table->unique('slug');
            $table->unique('code');
            $table->index(['has_variants', 'is_active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('item_types');
    }
};
