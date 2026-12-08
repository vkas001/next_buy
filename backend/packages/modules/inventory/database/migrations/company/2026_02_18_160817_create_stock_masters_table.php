<?php

use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Item\ItemVariant;
use Ibiz\Modules\Setup\Models\Branch;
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
        Schema::create('stock_masters', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Branch::class)->nullable()->constrained()->nullOnDelete();
            $table->foreignIdFor(Item::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(ItemVariant::class)->nullable()->constrained()->nullOnDelete();
            $table->foreignIdFor(ItemUnit::class)->constrained()->cascadeOnDelete();
            // Optional bin-level location (warehouse module, design §15). Nullable
            // so branch-level stock stays the default; no FK because the
            // wh_locations table is created by the warehouse module migration
            // set which runs after inventory.
            $table->unsignedBigInteger('location_id')->nullable();
            $table->index('location_id', 'stock_masters_location_id_index');
            $table->decimal('opening_quantity', 15, 3)->default(0);
            $table->bigInteger('opening_value')->default(0);
            $table->decimal('current_quantity', 15, 3)->default(0);
            $table->decimal('reserved_quantity', 15, 3)->default(0);
            $table->decimal('available_quantity', 15, 3)->default(0);
            $table->decimal('unit_quantity', 15, 3)->default(0);
            $table->bigInteger('average_cost')->default(0);
            $table->bigInteger('last_purchase_cost')->default(0);
            $table->decimal('minimum_stock_level', 15, 3)->default(0);
            $table->decimal('maximum_stock_level', 15, 3)->default(0);
            $table->decimal('reorder_level', 15, 3)->default(0);
            $table->string('stock_status', 20)->nullable();

            $table->unique(['branch_id', 'item_id', 'item_variant_id', 'item_unit_id'], 'stock_masters_uq');
            $table->index('item_variant_id', 'stock_masters_item_variant_id_index');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_masters');
    }
};
