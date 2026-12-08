<?php

use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Stock\StockBatch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_document_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('line_no')->nullable();

            // Item identity
            $table->foreignIdFor(Item::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(ItemUnit::class)->constrained()->restrictOnDelete();
            $table->foreignIdFor(StockBatch::class)->nullable()->constrained()->nullOnDelete();
            $table->text('description')->nullable();

            // Pricing
            $table->decimal('quantity', 15, 3);
            $table->bigInteger('unit_price');
            // Per-line cost snapshot captured at post (integer minor units).
            // Returns restore stock at THIS value, never a current-master join.
            $table->integer('unit_cost')->default(0);
            $table->bigInteger('subtotal')->virtualAs('CAST(quantity * unit_price AS SIGNED)');

            // Discounts
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->bigInteger('discount_amount')->default(0);
            $table->enum('discount_type', ['percentage', 'fixed'])->default('percentage');

            // Tax
            $table->foreignId('tax_id')->nullable()->constrained('tax_categories')->nullOnDelete();
            $table->decimal('tax_percent', 5, 2)->default(0);
            $table->bigInteger('tax_amount')->default(0);
            $table->decimal('vat_rate', 5, 2)->default(0);
            $table->decimal('cess_percent', 5, 2)->default(0);
            $table->bigInteger('cess_amount')->default(0);

            // Totals
            $table->bigInteger('total_amount')->virtualAs('subtotal - discount_amount + tax_amount + cess_amount');
            $table->bigInteger('net_amount')->default(0);

            // Promotion
            $table->foreignId('promotion_id')->nullable()->constrained('promotions')->nullOnDelete();
            $table->bigInteger('promotion_discount')->default(0);

            // Stock tracking
            $table->decimal('quantity_delivered', 15, 3)->default(0);
            $table->decimal('quantity_invoiced', 15, 3)->default(0);
            $table->decimal('quantity_returned', 15, 3)->default(0);

            $table->enum('status', ['pending', 'delivered', 'cancelled'])->default('pending');
            $table->text('notes')->nullable();
            $table->timestamps();

            // variants
            $table->foreignId('item_variant_id')->nullable();

            $table->index(['sales_document_id', 'item_id']);
            $table->index(['item_id', 'status']);
            $table->index('line_no');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_document_items');
    }
};
