<?php

use Ibiz\Modules\Inventory\Models\Item\ItemVariant;
use Ibiz\Modules\Inventory\Models\Item\VariantAttribute;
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
        Schema::create('item_variant_attribute_links', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(ItemVariant::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(VariantAttributeValue::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(VariantAttribute::class)->constrained()->cascadeOnDelete();

            $table->unique(['item_variant_id', 'variant_attribute_id'], 'unique_variant_attribute_link');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('item_variant_attribute_links');
    }
};
