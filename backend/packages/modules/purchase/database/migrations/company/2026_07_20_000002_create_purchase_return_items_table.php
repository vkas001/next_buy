<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_return_items', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('purchase_return_id')->constrained('purchase_returns')->cascadeOnDelete();
            $table->foreignId('purchase_bill_item_id')->constrained('purchase_bill_items')->restrictOnDelete();

            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('item_variant_id')->nullable()->constrained('item_variants')->nullOnDelete();
            $table->foreignId('item_unit_id')->nullable()->constrained('item_units')->nullOnDelete();
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->index('warehouse_id', 'purchase_return_items_warehouse_index');

            $table->unsignedInteger('line_no')->nullable();

            $table->decimal('quantity', 15, 3);
            $table->bigInteger('rate');
            $table->bigInteger('discount_amount')->default(0);
            $table->bigInteger('taxable_amount')->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->bigInteger('tax_amount')->default(0);
            $table->bigInteger('line_total')->default(0);

            $table->text('reason')->nullable();
            $table->text('notes')->nullable();

            $table->timestamps();

            $table->index('purchase_return_id', 'purchase_return_items_return_index');
            $table->index('purchase_bill_item_id', 'purchase_return_items_bill_item_index');
            $table->index('item_id', 'purchase_return_items_item_index');
            $table->index('item_variant_id', 'purchase_return_items_variant_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_return_items');
    }
};
