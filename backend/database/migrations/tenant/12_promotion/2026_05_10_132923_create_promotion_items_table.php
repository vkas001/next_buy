<?php

use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemGroup;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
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
        Schema::create('promotion_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promotion_id')->constrained('promotions')->cascadeOnDelete();
            $table->foreignIdFor(Item::class)->nullable()->constrained()->cascadeOnDelete(); // NULL = all items
            $table->foreignIdFor(ItemUnit::class)->nullable()->constrained()->nullOnDelete(); // NULL = all units
            $table->foreignIdFor(TaxCategory::class, 'category_id')->nullable()->constrained('tax_categories')->nullOnDelete();
            $table->foreignIdFor(ItemGroup::class)->nullable()->constrained()->nullOnDelete();

            $table->enum('applicability_type', ['include', 'exclude'])->default('include');
            $table->timestamps();

            $table->index(['promotion_id', 'item_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('promotion_items');
    }
};
