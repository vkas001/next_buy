<?php

use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\VariantAttributeValue;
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
        Schema::create('item_variant_attribute_values', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Item::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(VariantAttributeValue::class)->constrained()->cascadeOnDelete();

            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);

            $table->unique(['item_id', 'variant_attribute_value_id'], 'item_var_attr_vals_item_id_val_id_unique');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('item_variant_attribute_values');
    }
};
