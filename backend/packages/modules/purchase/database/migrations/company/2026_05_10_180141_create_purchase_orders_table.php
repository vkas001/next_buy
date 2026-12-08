<?php

use Ibiz\Modules\Purchase\Models\PurchaseType;
use Ibiz\Modules\Setup\Models\Branch;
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
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Branch::class)->nullable()->constrained()->nullOnDelete();
            $table->foreignIdFor(PurchaseType::class)->nullable()->constrained()->nullOnDelete();
            $table->string('po_number', 50)->unique();
            $table->foreignId('supplier_account_id')->cascadeOnDelete();
            $table->foreignId('created_by_user_id');

            $table->date('order_date');
            $table->date('expected_delivery_date')->nullable();
            $table->date('delivery_date')->nullable();

            $table->enum('status', [
                'draft',
                'submitted',
                'partially_received',
                'fully_received',
                'cancelled',
            ])->default('draft');

            // PO approval workflow (design §15: PO + multi-level approval). Kept
            // single-level: submit leaves the order `pending`; an approver marks
            // it `approved` or `rejected`. Approval never gates stock — GRN is
            // the stock document (design §3.1/§3.2).
            $table->enum('approval_status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->foreignId('approved_by_user_id')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->text('approval_notes')->nullable();

            $table->text('notes')->nullable();
            $table->text('terms_conditions')->nullable();

            // Financials
            $table->bigInteger('subtotal')->default(0);
            $table->bigInteger('tax_amount')->default(0);
            $table->bigInteger('discount_amount')->default(0);
            $table->bigInteger('shipping_cost')->default(0);
            $table->bigInteger('total_amount')->default(0);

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

            $table->index(['supplier_account_id', 'order_date']);
            $table->index(['branch_id', 'order_date'], 'idx_po_ctx_date');
            $table->index(['status', 'expected_delivery_date']);
            $table->index(['approval_status', 'status'], 'idx_po_approval_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_orders');
    }
};
