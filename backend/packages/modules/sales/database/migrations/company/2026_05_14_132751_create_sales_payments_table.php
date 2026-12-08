<?php

use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Masters\Models\PaymentMethod;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_payments', function (Blueprint $table) {
            $table->id();

            // Tenant scope
            $table->foreignIdFor(FiscalYear::class)->nullable()->constrained()->cascadeOnDelete();

            // Document link
            $table->foreignId('sales_document_id')->constrained()->cascadeOnDelete();

            // Payment method
            $table->foreignIdFor(PaymentMethod::class)->nullable()->constrained()->nullOnDelete();

            // Payment identity
            $table->string('payment_number', 50)->nullable()->index();
            $table->date('payment_date');
            $table->string('payment_type', 50)->default('cash');

            // Amounts
            $table->bigInteger('amount');
            $table->bigInteger('tender_amount')->nullable()->comment('Amount tendered by customer (POS cash)');
            $table->bigInteger('change_due')->nullable()->comment('Change returned to customer (POS cash)');

            // Status tracking
            $table->string('payment_status', 30)->default('completed');
            $table->bigInteger('captured_amount')->nullable();
            $table->bigInteger('refunded_amount')->default(0);
            $table->text('failure_reason')->nullable();
            $table->timestamp('processed_at')->nullable();

            // Card / bank details
            $table->string('reference_number')->nullable();
            $table->string('card_type', 50)->nullable();
            $table->string('bank_name')->nullable();
            $table->date('expected_clearance_date')->nullable();
            $table->date('cleared_date')->nullable();

            // POS metadata
            $table->string('pos_transaction_id', 100)->nullable()->index();
            $table->text('card_swipe_data')->nullable();

            // Audit
            $table->foreignId('created_by_user_id')->nullable()->nullOnDelete();
            $table->text('notes')->nullable();

            // Money-precision snapshot (R58/R59): the document freezes the
            // company's factor/scales/rounding at creation so a later
            // CompanyCurrencySetting change never reinterprets history.
            $table->unsignedBigInteger('currency_id')->nullable();
            $table->string('currency_code', 3)->nullable();
            $table->unsignedInteger('amount_factor')->default(100);
            $table->unsignedTinyInteger('calculation_scale')->default(2);
            $table->unsignedTinyInteger('posting_scale')->default(2);
            $table->string('rounding_method')->default('half_up');

            $table->timestamps();

            // Indexes
            $table->index(['sales_document_id', 'payment_type']);
            $table->index(['payment_date']);
            $table->index(['sales_document_id', 'payment_status']);
            $table->index(['payment_method_id', 'payment_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_payments');
    }
};
