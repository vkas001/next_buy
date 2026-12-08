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
        Schema::create('variant_attributes', function (Blueprint $table) {
            $table->id();

            $table->string('name');        // "Size", "Color", "Material"
            $table->string('slug');
            $table->string('code', 50);  // "SIZE", "COLOR", "MATERIAL"

            // Display Configuration
            $table->enum('display_type', [
                'select',      // Dropdown
                'button',      // Color swatch, size buttons
                'radio',       // Radio buttons
                'image',        // Image swatch (for colors)
            ])->default('select');

            // Special Types
            $table->boolean('is_color')->default(false);
            $table->string('color_code_type')->nullable();  // 'hex', 'rgb', 'css_name'

            $table->boolean('is_required')->default(true);
            $table->boolean('is_filterable')->default(true);
            $table->integer('sort_order')->default(0);

            $table->timestamps();

            $table->unique('slug');
            $table->unique('code');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('variant_attributes');
    }
};
