<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_payment_allocations', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('supplier_payment_id')->constrained('supplier_payments')->cascadeOnDelete();
            $table->foreignId('purchase_bill_id')->constrained('purchase_bills')->cascadeOnDelete();
            $table->bigInteger('amount');

            $table->timestamps();

            $table->unique(
                ['supplier_payment_id', 'purchase_bill_id'],
                'supplier_payment_allocations_payment_bill_unique'
            );
            $table->index('supplier_payment_id', 'supplier_payment_allocations_payment_index');
            $table->index('purchase_bill_id', 'supplier_payment_allocations_bill_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_payment_allocations');
    }
};
