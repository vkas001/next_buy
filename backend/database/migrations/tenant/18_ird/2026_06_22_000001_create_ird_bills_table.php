<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ird_bills', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('fiscal_year')->nullable();
            $table->unsignedBigInteger('fiscal_year_id')->nullable();
            $table->string('bill_date_np', 20)->nullable();
            $table->string('bill_no', 50);
            $table->string('customer_name')->nullable();
            $table->string('customer_pan', 20)->nullable();
            $table->date('bill_date');
            $table->bigInteger('amount')->default(0);
            $table->bigInteger('discount')->default(0);
            $table->bigInteger('taxable_amount')->default(0);
            $table->bigInteger('tax_amount')->default(0);
            $table->bigInteger('total_amount')->default(0);
            $table->boolean('is_sync_with_ird')->default(false);
            $table->boolean('is_bill_printed')->default(false);
            $table->boolean('is_bill_active')->default(true);
            $table->timestamp('printed_time')->nullable();
            $table->string('entered_by')->nullable();
            $table->string('printed_by')->nullable();
            $table->boolean('is_realtime')->default(false);
            $table->text('payment_method')->nullable();
            $table->bigInteger('vat_refund_amount')->default(0);
            $table->text('transaction_id')->nullable();
            $table->timestamps();

            $table->index('branch_id');
            $table->index('fiscal_year');
            $table->index('bill_no');
            $table->index('customer_name');
            $table->index('customer_pan');
            $table->index('bill_date');
            $table->index('is_sync_with_ird');
            $table->index('is_bill_printed');
            $table->index('is_bill_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ird_bills');
    }
};
