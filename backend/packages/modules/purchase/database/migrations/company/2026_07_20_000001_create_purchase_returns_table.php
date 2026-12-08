<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_returns', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('fiscal_year_id')->constrained('fiscal_years')->cascadeOnDelete();
            $table->foreignId('purchase_bill_id')->constrained('purchase_bills')->restrictOnDelete();
            $table->foreignId('supplier_account_id')->restrictOnDelete();

            $table->string('return_number', 50);
            $table->date('return_date');
            $table->string('supplier_note_number', 100)->nullable();
            $table->date('supplier_note_date')->nullable();
            $table->text('reason')->nullable();
            $table->string('reference_no', 100)->nullable();
            $table->text('narration')->nullable();

            $table->enum('status', ['draft', 'posted', 'reversed'])->default('draft');

            $table->bigInteger('gross_amount')->default(0);
            $table->bigInteger('discount_amount')->default(0);
            $table->bigInteger('taxable_amount')->default(0);
            $table->bigInteger('tax_amount')->default(0);
            $table->bigInteger('bill_sundry_amount')->default(0);
            $table->bigInteger('round_off')->default(0);
            $table->bigInteger('grand_total')->default(0);
            $table->boolean('reverse_tds')->default(false);
            $table->bigInteger('tds_amount')->default(0);
            $table->timestamp('reversed_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->nullOnDelete();
            $table->foreignId('reversal_voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->text('reversal_reason')->nullable();

            $table->foreignId('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();

            $table->foreignId('created_by')->nullable()->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->nullOnDelete();
            $table->foreignId('posted_by')->nullable()->nullOnDelete();
            $table->timestamp('posted_at')->nullable();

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
                ['fiscal_year_id', 'return_number'],
                'purchase_returns_scope_return_no_unique'
            );
            $table->index('purchase_bill_id', 'purchase_returns_bill_index');
            $table->index('supplier_account_id', 'purchase_returns_supplier_index');
            $table->index('status', 'purchase_returns_status_index');
            $table->index('return_date', 'purchase_returns_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_returns');
    }
};
