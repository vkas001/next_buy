<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_bill_items', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('purchase_bill_id')->constrained('purchase_bills')->cascadeOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->constrained('purchase_orders')->nullOnDelete();
            $table->foreignId('purchase_order_item_id')->nullable()->constrained('purchase_order_items')->nullOnDelete();
            $table->foreignId('good_receipt_note_id')->nullable()->constrained('good_receipt_notes')->nullOnDelete();
            $table->foreignId('good_receipt_item_id')->nullable()->constrained('good_receipt_items')->nullOnDelete();

            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignId('item_variant_id')->nullable()->constrained('item_variants')->nullOnDelete();
            $table->foreignId('item_unit_id')->nullable()->constrained('item_units')->nullOnDelete();

            $table->decimal('quantity', 15, 3);
            $table->bigInteger('rate');
            $table->bigInteger('discount_amount')->default(0);
            $table->bigInteger('tax_amount')->default(0);
            $table->bigInteger('line_total')->default(0);

            $table->timestamps();

            $table->index('purchase_bill_id', 'purchase_bill_items_bill_index');
            $table->index('purchase_order_id', 'purchase_bill_items_order_index');
            $table->index('good_receipt_note_id', 'purchase_bill_items_grn_index');
            $table->index('item_id', 'purchase_bill_items_item_index');
            $table->index('item_variant_id', 'purchase_bill_items_variant_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_bill_items');
    }
};
