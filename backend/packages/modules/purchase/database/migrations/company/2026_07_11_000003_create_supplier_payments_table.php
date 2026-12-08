<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_payments', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('fiscal_year_id')->constrained('fiscal_years')->cascadeOnDelete();
            $table->foreignId('supplier_account_id')->cascadeOnDelete();

            $table->string('payment_no', 50);
            $table->date('payment_date');
            $table->foreignId('payment_method_id')->nullable()->constrained('payment_methods')->nullOnDelete();
            // cash_bank_account_id references tenant-tier `accounts` (no FK from company DB)
            $table->foreignId('cash_bank_account_id')->nullable()->index();
            $table->bigInteger('amount');
            $table->string('reference_no')->nullable();
            $table->text('notes')->nullable();
            $table->enum('status', ['draft', 'posted', 'cancelled'])->default('draft');

            $table->foreignId('created_by')->nullable()->nullOnDelete();
            $table->foreignId('posted_by')->nullable()->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();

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

            $table->unique(
                ['fiscal_year_id', 'payment_no'],
                'supplier_payments_scope_payment_no_unique'
            );
            $table->index(['supplier_account_id', 'payment_date'], 'supplier_payments_supplier_date_index');
            $table->index(['status', 'payment_date'], 'supplier_payments_status_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_payments');
    }
};
