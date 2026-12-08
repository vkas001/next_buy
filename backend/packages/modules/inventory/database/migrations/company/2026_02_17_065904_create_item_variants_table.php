<?php

use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Masters\Models\TaxCategory;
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
        Schema::create('item_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Item::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(TaxCategory::class)->nullable()->constrained()->nullOnDelete();

            // Unique Identification
            $table->string('sku', 100);           // "TSHIRT-S-RED"
            $table->string('barcode', 100)->nullable();
            $table->string('mpn', 100)->nullable();          // Manufacturer Part Number

            // Variant Attributes (Denormalized for quick access)
            $table->string('attr_value_1')->nullable()->index();   // Size: "S"
            $table->string('attr_value_2')->nullable()->index();   // Color: "Red"
            $table->string('attr_value_3')->nullable()->index();   // Material: "Cotton"
            $table->json('variant_attributes')->nullable();         // Full attributes JSON

            // Variant Name
            $table->string('variant_name')->nullable();      // "T-Shirt - Small / Red"

            // Pricing (Overrides parent item pricing)
            $table->bigInteger('purchase_price')->nullable();
            $table->bigInteger('sale_price')->nullable();
            $table->bigInteger('mrp')->nullable();
            $table->bigInteger('min_sale_price')->nullable();

            // Costing & Dimensions
            $table->decimal('weight', 10, 3)->nullable();    // In kg
            $table->decimal('length', 10, 2)->nullable();    // In cm
            $table->decimal('width', 10, 2)->nullable();
            $table->decimal('height', 10, 2)->nullable();

            // Inventory
            $table->boolean('track_inventory')->default(true);
            $table->foreignId('min_stock_unit_id')->nullable()->constrained('item_units')->nullOnDelete();
            $table->decimal('minimum_stock', 15, 3)->default(0);
            $table->integer('reorder_level')->nullable();
            $table->integer('reorder_quantity')->nullable();

            // Stock Status
            $table->enum('stock_status', [
                'in_stock',
                'out_of_stock',
                'pre_order',
                'backorder',
                'discontinued',
            ])->default('in_stock');

            // Status
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);   // Default variant when item selected
            $table->integer('sort_order')->default(0);

            // Indexes
            $table->unique('sku');
            $table->unique('barcode');
            $table->index(['item_id', 'is_active']);
            $table->index(['sku']);
            $table->index(['sale_price']);
            $table->index(['attr_value_1', 'attr_value_2']);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('item_variants');
    }
};
