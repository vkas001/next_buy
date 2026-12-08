<?php

use Ibiz\Modules\Purchase\Models\PurchaseOrder;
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
        Schema::create('good_receipt_notes', function (Blueprint $table) {
            $table->id();
            $table->string('grn_number', 50)->unique();
            $table->foreignIdFor(PurchaseOrder::class)->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supplier_account_id')->cascadeOnDelete();
            $table->foreignId('received_by_user_id');

            $table->date('receipt_date');
            $table->string('supplier_invoice_number')->nullable();
            $table->date('supplier_invoice_date')->nullable();

            $table->enum('status', ['draft', 'confirmed', 'cancelled'])->default('draft');
            $table->text('notes')->nullable();

            $table->timestamps();

            $table->index(['purchase_order_id']);
            $table->index(['supplier_account_id', 'receipt_date']);
            $table->index(['grn_number', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('good_receipt_notes');
    }
};
