<?php

use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Item\ItemVariant;
use Ibiz\Modules\Inventory\Models\Item\PriceList;
use Ibiz\Modules\Inventory\Models\Item\PriceTier;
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
        Schema::create('item_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Item::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(ItemUnit::class)->nullable()->constrained()->nullOnDelete(); // NULL = base unit
            $table->foreignIdFor(PriceTier::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(PriceList::class)->nullable()->constrained()->nullOnDelete();
            $table->foreignIdFor(ItemVariant::class)->nullable()->constrained()->cascadeOnDelete(); // NULL = applies to all variants of the item

            // Price amounts
            $table->bigInteger('purchase_price')->default(0);  // Our cost
            $table->bigInteger('sale_price')->default(0);     // Selling price
            $table->bigInteger('mrp')->default(0);            // Maximum retail price
            $table->bigInteger('min_sale_price')->default(0); // Minimum allowed

            // Discount limits
            $table->decimal('max_discount_percent', 5, 2)->default(0);
            $table->bigInteger('max_discount_amount')->default(0);

            // Quantity breaks (volume pricing)
            $table->decimal('min_quantity', 15, 3)->default(1);
            $table->decimal('max_quantity', 15, 3)->nullable();    // NULL = unlimited

            // Tax handling
            $table->boolean('is_tax_inclusive')->default(false);
            $table->foreignIdFor(TaxCategory::class)->nullable()->constrained()->nullOnDelete();

            // Validity period
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();

            // Priority (which price wins if multiple match)
            $table->integer('priority')->default(0);

            // Status
            $table->boolean('is_active')->default(true);

            // Audit
            $table->foreignId('created_by_user_id')->restrictOnDelete();
            $table->foreignId('updated_by_user_id')->nullable()->nullOnDelete();

            $table->timestamps();
            $table->softDeletes();

            // Indexes
            $table->index(['item_id', 'item_unit_id', 'price_tier_id']);
            $table->index(['item_id', 'price_tier_id', 'is_active'], 'idx_prices_item_tier_active');
            $table->index(['price_list_id', 'valid_from', 'valid_to']);
            $table->index(['min_quantity', 'max_quantity']);
            $table->index(['valid_from', 'valid_to']);

            // Ensure we don't have overlapping price definitions
            // Same item + unit + tier + list + quantity range should be unique
            $table->unique(
                ['item_id', 'item_unit_id', 'price_tier_id', 'price_list_id', 'min_quantity'],
                'unique_item_price'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('item_prices');
    }
};
