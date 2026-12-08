<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_bills', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('fiscal_year_id')->constrained('fiscal_years')->cascadeOnDelete();
            $table->foreignId('supplier_account_id')->cascadeOnDelete();
            $table->foreignId('purchase_type_id')->nullable()->constrained('purchase_types')->nullOnDelete();

            $table->string('bill_no', 50);
            $table->string('supplier_bill_no')->nullable();
            $table->date('bill_date');
            $table->date('due_date')->nullable();
            $table->enum('status', ['draft', 'posted', 'cancelled'])->default('draft');

            // Source links are code-level polymorphic references; they have no target FK.
            $table->string('source_type', 100)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();

            $table->bigInteger('subtotal')->default(0);
            $table->bigInteger('discount_total')->default(0);
            $table->bigInteger('tax_total')->default(0);
            $table->bigInteger('sundry_total')->default(0);
            $table->bigInteger('grand_total')->default(0);
            $table->bigInteger('paid_amount')->default(0);
            $table->bigInteger('balance_amount')->default(0);
            $table->text('notes')->nullable();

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
                ['fiscal_year_id', 'bill_no'],
                'purchase_bills_scope_bill_no_unique'
            );
            $table->index(['supplier_account_id', 'bill_date'], 'purchase_bills_supplier_date_index');
            $table->index(['status', 'bill_date'], 'purchase_bills_status_date_index');
            $table->index(['source_type', 'source_id'], 'purchase_bills_source_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_bills');
    }
};
