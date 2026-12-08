<?php

use Ibiz\Modules\Inventory\Models\Brand;
use Ibiz\Modules\Inventory\Models\Item\ItemGroup;
use Ibiz\Modules\Inventory\Models\Item\ItemType;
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
        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(ItemGroup::class)->nullable()->constrained()->nullOnDelete();
            $table->foreignIdFor(Brand::class)->nullable()->constrained()->nullOnDelete();

            $table->string('name')->index();
            $table->string('slug');
            $table->string('code')->nullable()->index();
            $table->text('description')->nullable();
            $table->string('alias')->nullable()->index();
            $table->string('print_name')->nullable()->index();

            // Item Type Configuration
            $table->foreignIdFor(ItemType::class)->constrained()->cascadeOnDelete();

            $table->string('sku_prefix')->nullable()->index();
            $table->foreignIdFor(TaxCategory::class)->nullable()->constrained()->nullOnDelete();
            $table->string('hsn_code')->nullable();
            // Standard costing (design §3/§15): per-item standard cost in minor
            // units, used as the valuation layer when the company's costing
            // method is `standard`. 0 means "unset" (falls back to average cost).
            $table->bigInteger('standard_cost')->default(0);
            $table->integer('reorder_level')->nullable();
            $table->boolean('track_inventory')->default(true);
            $table->boolean('is_self_manufactured')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->json('metadata')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->unique('name');
            $table->unique('code');
            $table->unique('alias');
            $table->unique('print_name');
            $table->unique('slug');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('items');
    }
};
