<?php

use Ibiz\Modules\Inventory\Models\Item\VariantAttribute;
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
        Schema::create('variant_attribute_values', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(VariantAttribute::class)->constrained()->cascadeOnDelete();

            $table->string('value');         // "S", "M", "Red", "Blue"
            $table->string('label')->nullable();  // "Small", "Medium", "Red Color"
            $table->string('slug');

            // For Color Attributes
            $table->string('color_hex')->nullable();      // "#FF0000"

            // For Size/Ordering
            $table->integer('sort_weight')->default(0);   // S=1, M=2, L=3, XL=4

            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);

            $table->timestamps();

            $table->unique(['variant_attribute_id', 'value']);
            $table->unique(['variant_attribute_id', 'slug']);
            $table->index(['variant_attribute_id', 'is_active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('variant_attribute_values');
    }
};
