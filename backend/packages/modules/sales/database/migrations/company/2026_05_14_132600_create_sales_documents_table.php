<?php

use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Sales\Models\SalesDocumentType;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_documents', function (Blueprint $table) {
            $table->id();

            // Context
            $table->foreignIdFor(FiscalYear::class)->nullable()->constrained()->cascadeOnDelete();
            $table->foreignIdFor(Branch::class)->nullable()->constrained()->nullOnDelete();
            $table->foreignIdFor(CompanyAccount::class)->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('company_customer_id')->nullable()->nullOnDelete();
            $table->foreignId('sales_person_id')->nullable()->nullOnDelete();

            // Document identity
            $table->string('document_number', 50);
            $table->foreignIdFor(SalesDocumentType::class)->nullable()->constrained()->nullOnDelete();
            $table->enum('document_status', ['draft', 'posted', 'cancelled'])->default('draft')->index();

            // Parent document linkage (returns/credit notes)
            $table->foreignId('parent_document_id')->nullable()->constrained('sales_documents')->nullOnDelete();

            // Reference
            $table->string('series', 20)->nullable();
            $table->string('reference_no')->nullable();

            // Dates
            $table->date('document_date');
            $table->date('valid_until')->nullable();
            $table->date('expected_delivery_date')->nullable();
            $table->date('delivery_date')->nullable();
            $table->date('invoice_date')->nullable();
            $table->date('due_date')->nullable();

            // Payment terms
            $table->enum('payment_terms', ['cash', 'credit', 'card', 'cheque', 'online'])->default('cash');
            $table->integer('credit_days')->default(0);

            // POS specific
            $table->boolean('is_pos')->default(false);
            $table->string('pos_terminal_id')->nullable();
            $table->unsignedBigInteger('terminal_session_id')->nullable()->index();
            $table->string('cashier_name')->nullable();
            $table->string('counter_number')->nullable();

            // Shipping / Delivery
            $table->string('shipping_address')->nullable();
            $table->string('billing_address')->nullable();
            $table->string('delivery_person_name')->nullable();
            $table->string('tracking_number')->nullable();

            // Financials
            $table->bigInteger('subtotal')->default(0);
            $table->bigInteger('discount_amount')->default(0);
            $table->bigInteger('tax_amount')->default(0);
            $table->bigInteger('bill_sundry_amount')->default(0);
            $table->bigInteger('shipping_charge')->default(0);
            $table->bigInteger('round_off')->default(0);
            $table->bigInteger('total_amount')->default(0);
            $table->bigInteger('amount_paid')->default(0);
            $table->bigInteger('paid_amount')->default(0);
            $table->bigInteger('balance_due')->virtualAs('total_amount - amount_paid');

            // Status flags
            $table->boolean('is_stock_reserved')->default(false);
            $table->boolean('is_stock_deducted')->default(false);
            $table->boolean('is_accounting_posted')->default(false);

            // References
            $table->foreignId('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->foreignId('promotion_id')->nullable()->constrained('promotions')->nullOnDelete();
            $table->string('coupon_code')->nullable();

            // Workflow timestamps
            $table->foreignId('created_by_user_id');
            $table->foreignId('approved_by_user_id')->nullable()->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();

            // Notes
            $table->text('notes')->nullable();
            $table->text('terms_conditions')->nullable();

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
            $table->softDeletes();

            // Indexes
            $table->unique(['fiscal_year_id', 'sales_document_type_id', 'document_number'], 'sales_doc_unique_number');
            $table->index(['company_customer_id', 'document_date']);
            $table->index(['sales_document_type_id', 'document_status']);
            $table->index(['is_pos', 'pos_terminal_id']);
            $table->index(['due_date']);
            $table->index(['branch_id', 'fiscal_year_id', 'document_status', 'document_date'], 'idx_sales_ctx_status_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_documents');
    }
};
